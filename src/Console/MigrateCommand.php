<?php

/*
 * This file is part of PhpSpecMigrate, a tool to assist on the migration
 * from phpspec <=8.* to phpspec 9.*
 *
 * (c) Marcello Duarte <marcello.duarte@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PhpSpec\Migrate\Console;

use FilesystemIterator;
use PhpSpec\Migrate\Converter\ConversionResult;
use PhpSpec\Migrate\Converter\SpecConverter;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Converts the resolved legacy spec files and reports the outcome.
 *
 * By default each converted file is written next to its source as a `.spec.php`
 * file. {@see Input::$outputDir} instead mirrors the source tree under a separate
 * root, and {@see Input::$inPlace} replaces each source and deletes the original
 * (after a single confirmation). Files that cannot be fully converted are skipped
 * and listed, unless {@see Input::$tryHard} is set (then they are written with
 * `// TODO` markers). {@see Input::$dryRun} previews without writing, deleting, or
 * prompting; {@see Input::$force} overwrites existing targets; {@see Input::$quiet}
 * suppresses the report.
 */
final class MigrateCommand
{
    /**
     * @param SpecConverter $converter the converter used to transform each spec file
     */
    public function __construct(private readonly SpecConverter $converter = new SpecConverter())
    {
    }

    /**
     * Runs the migration over the given input.
     *
     * @param Input          $input     the parsed command-line input
     * @param Output         $output    the destination for the report
     * @param Confirmer|null $confirmer used to confirm the destructive `--in-place` mode;
     *                                 defaults to a {@see StdinConfirmer}
     *
     * @return int the exit code (0 on success, 1 on invalid option combination)
     */
    public function run(Input $input, Output $output, ?Confirmer $confirmer = null): int
    {
        $confirmer ??= new StdinConfirmer();

        if ($input->inPlace && $input->outputDir !== null) {
            $output->writeln('Error: --in-place and --output-dir cannot be used together.');

            return 1;
        }

        $files = $this->collectSpecFiles($input->paths, $input, $output);
        if ($files === []) {
            if (!$input->quiet) {
                $output->writeln('No spec files found.');
            }

            return 0;
        }

        if ($input->inPlace && !$input->dryRun && !$this->confirmInPlace($files, $confirmer)) {
            if (!$input->quiet) {
                $output->writeln('Aborted.');
            }

            return 0;
        }

        $converted = 0;
        $skipped = [];

        foreach ($files as $specFile) {
            $result = $this->converter->convert((string) file_get_contents($specFile->source), $input->tryHard);

            if ($result->code() === '') {
                $skipped[$specFile->source] = ['Not a phpspec ObjectBehavior spec.'];
                continue;
            }

            if ($result->hasIssues() && !$input->tryHard) {
                $skipped[$specFile->source] = $result->issues();
                continue;
            }

            $target = $this->resolveTarget($specFile, $input);

            if (is_file($target) && !$input->force && !$input->dryRun) {
                $skipped[$specFile->source] = [sprintf('Target %s already exists (use --force to overwrite).', $target)];
                continue;
            }

            if (!$input->dryRun) {
                $this->writeFile($target, $result->code());

                if ($input->inPlace && $specFile->source !== $target) {
                    @unlink($specFile->source);
                }
            }

            $converted++;
            $this->reportConverted($output, $input, $specFile->source, $target, $result);
        }

        $this->reportSkipped($output, $input, $skipped);

        if (!$input->quiet) {
            $output->writeln(sprintf(
                '%s%d converted, %d skipped.',
                $input->dryRun ? '[dry-run] ' : '',
                $converted,
                count($skipped),
            ));
        }

        return 0;
    }

    /**
     * Asks the user to confirm the destructive in-place conversion.
     *
     * @param SpecFile[] $files     the files that would be converted in place
     * @param Confirmer  $confirmer the confirmer to ask
     *
     * @return bool true when the user confirms
     */
    private function confirmInPlace(array $files, Confirmer $confirmer): bool
    {
        return $confirmer->confirm(
            sprintf(
                'This will convert %d file(s) in place and delete the original *Spec.php files. Continue?',
                count($files),
            ),
            Confirmer::N,
        );
    }

    /**
     * Expands the given paths into a sorted, de-duplicated list of spec files.
     *
     * Files are taken verbatim (relative path = basename); directories are searched
     * recursively for `*Spec.php` (relative path = the path below the directory).
     * Paths that do not exist produce a warning and are skipped.
     *
     * @param string[] $paths  the file/directory paths from the command line
     * @param Input    $input  the parsed input (for the quiet flag)
     * @param Output   $output the destination for warnings
     *
     * @return SpecFile[] the resolved spec files, keyed/sorted by source path
     */
    private function collectSpecFiles(array $paths, Input $input, Output $output): array
    {
        $files = [];

        foreach ($paths as $path) {
            if (is_file($path)) {
                $files[$path] = new SpecFile($path, basename($path));
                continue;
            }

            if (is_dir($path)) {
                $root = rtrim($path, '/\\');
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
                );
                foreach ($iterator as $entry) {
                    if ($entry->isFile() && str_ends_with($entry->getFilename(), 'Spec.php')) {
                        $source = $entry->getPathname();
                        $relative = ltrim(substr($source, strlen($root)), '/\\');
                        $files[$source] = new SpecFile($source, $relative);
                    }
                }
                continue;
            }

            if (!$input->quiet) {
                $output->writeln(sprintf('Path not found: %s', $path));
            }
        }

        ksort($files);

        return array_values($files);
    }

    /**
     * Computes the destination path for a converted spec.
     *
     * With `--output-dir` the converted file is placed under that root, preserving
     * the source's relative sub-directories; otherwise it is placed next to the
     * source (which is also the in-place destination). `FooSpec.php` becomes
     * `Foo.spec.php`; any other `*.php` name simply gains the `.spec.php` suffix.
     *
     * @param SpecFile $specFile the discovered source file
     * @param Input    $input    the parsed input (for the output directory)
     *
     * @return string the destination `.spec.php` path
     */
    private function resolveTarget(SpecFile $specFile, Input $input): string
    {
        $name = basename($specFile->source);
        $converted = str_ends_with($name, 'Spec.php')
            ? preg_replace('/Spec\.php$/', '.spec.php', $name)
            : preg_replace('/\.php$/', '.spec.php', $name);

        if ($input->outputDir !== null) {
            $relativeDir = dirname($specFile->relativePath);
            $base = rtrim($input->outputDir, '/\\') . ($relativeDir === '.' ? '' : '/' . $relativeDir);

            return $base . '/' . $converted;
        }

        return dirname($specFile->source) . '/' . $converted;
    }

    /**
     * Writes a file, creating its parent directories when necessary.
     *
     * @param string $target the destination path
     * @param string $code   the file contents
     */
    private function writeFile(string $target, string $code): void
    {
        $dir = dirname($target);
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }

        file_put_contents($target, $code);
    }

    /**
     * Reports a successfully converted file (and any TODO issues) unless quiet.
     *
     * @param Output           $output the destination for the report
     * @param Input            $input  the parsed input (for quiet and dry-run)
     * @param string           $source the source spec file path
     * @param string           $target the destination `.spec.php` path
     * @param ConversionResult $result the conversion result (source for the TODO issues)
     */
    private function reportConverted(
        Output $output,
        Input $input,
        string $source,
        string $target,
        ConversionResult $result,
    ): void {
        if ($input->quiet) {
            return;
        }

        $verb = $input->dryRun ? 'would convert' : 'converted';
        $output->writeln(sprintf('  %s -> %s (%s)', $source, $target, $verb));

        foreach ($result->issues() as $issue) {
            $output->writeln(sprintf('      TODO: %s', $issue));
        }

        foreach ($result->notes() as $note) {
            $output->writeln(sprintf('      note: %s', $note));
        }
    }

    /**
     * Reports the skipped files and their reasons unless quiet.
     *
     * @param Output                      $output  the destination for the report
     * @param Input                       $input   the parsed input (for the quiet flag)
     * @param array<string, list<string>> $skipped map of skipped file path => reasons
     */
    private function reportSkipped(Output $output, Input $input, array $skipped): void
    {
        if ($skipped === [] || $input->quiet) {
            return;
        }

        $output->writeln('');
        $output->writeln('Skipped files:');
        foreach ($skipped as $file => $reasons) {
            $output->writeln(sprintf('  skipped %s', $file));
            foreach ($reasons as $reason) {
                $output->writeln(sprintf('      - %s', $reason));
            }
        }
        $output->writeln('');
        $output->writeln('Re-run with --try-hard to convert these anyway (with // TODO markers).');
    }
}
