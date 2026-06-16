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

/**
 * The dependency-free console application: the top-level CLI entry point.
 *
 * It handles the meta-options (`--help`/`-h`, `--version`/`-V`) and the no-argument
 * case, then delegates the actual work to {@see MigrateCommand}. Output is written
 * through an injectable {@see Output}, keeping the whole flow testable without any
 * external console framework.
 */
final class Application
{
    /**
     * @param string         $name    the program name shown in usage/version output
     * @param string         $version the program version shown by `--version`
     * @param MigrateCommand $command the command that performs the migration
     */
    public function __construct(
        private readonly string $name,
        private readonly string $version,
        private readonly MigrateCommand $command = new MigrateCommand(),
    ) {
    }

    /**
     * Runs the application for the given argument vector.
     *
     * @param string[]    $argv   the full argument vector (including the script name at index 0)
     * @param Output|null $output the output to write to; defaults to STDOUT
     *
     * @return int the process exit code (0 on success, 1 when invoked without paths)
     */
    public function run(array $argv, ?Output $output = null): int
    {
        $output ??= new Output(\STDOUT);
        $args = array_slice($argv, 1);

        if (in_array('--version', $args, true) || in_array('-V', $args, true)) {
            $output->writeln(sprintf('%s %s', $this->name, $this->version));

            return 0;
        }

        if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
            $output->writeln($this->usage());

            return 0;
        }

        $input = ArgvParser::parse($args);

        if ($input->paths === []) {
            $output->writeln($this->usage());

            return 1;
        }

        return $this->command->run($input, $output);
    }

    /**
     * Builds the usage/help text.
     *
     * @return string the multi-line usage text
     */
    public function usage(): string
    {
        return <<<TXT
            {$this->name} {$this->version}

            Convert legacy phpspec specs (ObjectBehavior, >=8.3) to phpspec 9.0 (describe/it).

            Usage:
              {$this->name} [options] <path>...

            Arguments:
              path...        One or more legacy spec files or directories (searched
                             recursively for *Spec.php) to convert.

            Output:
              By default each converted file is written next to its source with the
              phpspec 9 suffix, leaving the original *Spec.php untouched, e.g.

                spec/App/CalculatorSpec.php  ->  spec/App/Calculator.spec.php

              Use --output-dir to write the converted tree elsewhere, or --in-place to
              replace the originals (see the options below).

            Options:
              --try-hard         Convert files with unconvertible constructs anyway,
                                 marking them with // TODO comments (default: skip them).
              --dry-run          Show what would be converted without writing any files.
              --output-dir=DIR   Write the converted tree under DIR, mirroring the source
                                 sub-directories, instead of next to each source.
              --in-place         Replace each source with its .spec.php form and delete the
                                 original (asks for confirmation). Cannot be combined with
                                 --output-dir.
              -f, --force        Overwrite the target .spec.php file if it already exists.
              -q, --quiet        Suppress the report output.
              -h, --help         Show this help.
              -V, --version      Show the version.

            Examples:
              {$this->name} spec/App/CalculatorSpec.php       Convert a single spec.
              {$this->name} spec/                             Convert a whole suite.
              {$this->name} --dry-run spec/                   Preview without writing.
              {$this->name} --try-hard spec/                  Convert tricky files too.
              {$this->name} --output-dir=spec9 spec/          Write the result under spec9/.
              {$this->name} --in-place spec/                  Replace the originals (confirms).
              {$this->name} --force spec/                     Re-convert, overwriting output.
            TXT;
    }
}
