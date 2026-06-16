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

namespace PhpSpec\Migrate\Tests\Console;

use PhpSpec\Migrate\Console\Confirmer;
use PhpSpec\Migrate\Console\Input;
use PhpSpec\Migrate\Console\MigrateCommand;
use PhpSpec\Migrate\Console\Output;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MigrateCommandTest extends TestCase
{
    private string $dir;

    /** @var resource */
    private $stream;

    private Output $output;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/phpspec-migrate-' . uniqid('', true);
        mkdir($this->dir, 0o777, true);

        $this->stream = fopen('php://memory', 'r+');
        $this->output = new Output($this->stream);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    private function display(): string
    {
        rewind($this->stream);

        return (string) stream_get_contents($this->stream);
    }

    private function writeLegacySpec(string $filename, string $body): string
    {
        $path = $this->dir . '/' . $filename;
        file_put_contents($path, $body);

        return $path;
    }

    private function simpleSpec(): string
    {
        return <<<'PHP'
            <?php

            namespace spec\App;

            use App\Calculator;
            use PhpSpec\ObjectBehavior;

            class CalculatorSpec extends ObjectBehavior
            {
                function it_is_initializable()
                {
                    $this->shouldHaveType(Calculator::class);
                }
            }
            PHP;
    }

    private function specWithIssues(): string
    {
        return <<<'PHP'
            <?php

            namespace spec\App;

            use App\Calculator;
            use PhpSpec\ObjectBehavior;

            class CalculatorSpec extends ObjectBehavior
            {
                function it_uses_an_unsupported_stub(\App\Repo $repo)
                {
                    $repo->find(1)->will(fn() => 1);
                }
            }
            PHP;
    }

    #[Test]
    public function it_writes_a_converted_spec_file_next_to_the_original(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->simpleSpec());

        $status = (new MigrateCommand())->run(new Input([$source]), $this->output);

        $target = $this->dir . '/Calculator.spec.php';
        self::assertSame(0, $status);
        self::assertFileExists($target);
        self::assertStringContainsString('describe(Calculator::class', (string) file_get_contents($target));
    }

    #[Test]
    public function dry_run_does_not_write_anything(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->simpleSpec());

        (new MigrateCommand())->run(new Input([$source], dryRun: true), $this->output);

        self::assertFileDoesNotExist($this->dir . '/Calculator.spec.php');
    }

    #[Test]
    public function it_skips_files_with_issues_by_default(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->specWithIssues());

        (new MigrateCommand())->run(new Input([$source]), $this->output);

        self::assertFileDoesNotExist($this->dir . '/Calculator.spec.php');
        self::assertStringContainsString('skip', strtolower($this->display()));
    }

    #[Test]
    public function try_hard_writes_files_with_issues_and_todo_markers(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->specWithIssues());

        (new MigrateCommand())->run(new Input([$source], tryHard: true), $this->output);

        $target = $this->dir . '/Calculator.spec.php';
        self::assertFileExists($target);
        self::assertStringContainsString('TODO', (string) file_get_contents($target));
    }

    #[Test]
    public function quiet_suppresses_the_report(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->simpleSpec());

        (new MigrateCommand())->run(new Input([$source], quiet: true), $this->output);

        self::assertSame('', $this->display());
        self::assertFileExists($this->dir . '/Calculator.spec.php');
    }

    #[Test]
    public function it_recurses_into_directories(): void
    {
        mkdir($this->dir . '/sub');
        file_put_contents($this->dir . '/sub/CalculatorSpec.php', $this->simpleSpec());

        (new MigrateCommand())->run(new Input([$this->dir]), $this->output);

        self::assertFileExists($this->dir . '/sub/Calculator.spec.php');
    }

    private function confirmer(bool $answer): Confirmer
    {
        return new class($answer) implements Confirmer {
            public function __construct(private bool $answer)
            {
            }

            public function confirm(string $question, string $default = Confirmer::Y): bool
            {
                return $this->answer;
            }
        };
    }

    #[Test]
    public function output_dir_mirrors_the_source_tree_and_keeps_the_original(): void
    {
        mkdir($this->dir . '/spec/App', 0o777, true);
        file_put_contents($this->dir . '/spec/App/CalculatorSpec.php', $this->simpleSpec());
        $out = $this->dir . '/out';

        (new MigrateCommand())->run(new Input([$this->dir . '/spec'], outputDir: $out), $this->output);

        self::assertFileExists($out . '/App/Calculator.spec.php');
        self::assertFileExists($this->dir . '/spec/App/CalculatorSpec.php');         // original kept
        self::assertFileDoesNotExist($this->dir . '/spec/App/Calculator.spec.php');  // not written next to source
    }

    #[Test]
    public function output_dir_for_a_single_file_writes_into_that_dir(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->simpleSpec());
        $out = $this->dir . '/out';

        (new MigrateCommand())->run(new Input([$source], outputDir: $out), $this->output);

        self::assertFileExists($out . '/Calculator.spec.php');
    }

    #[Test]
    public function in_place_deletes_the_original_after_confirmation(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->simpleSpec());

        (new MigrateCommand())->run(new Input([$source], inPlace: true), $this->output, $this->confirmer(true));

        self::assertFileExists($this->dir . '/Calculator.spec.php');
        self::assertFileDoesNotExist($source);
    }

    #[Test]
    public function in_place_aborts_when_confirmation_is_declined(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->simpleSpec());

        (new MigrateCommand())->run(new Input([$source], inPlace: true), $this->output, $this->confirmer(false));

        self::assertFileExists($source);
        self::assertFileDoesNotExist($this->dir . '/Calculator.spec.php');
        self::assertStringContainsString('Aborted', $this->display());
    }

    #[Test]
    public function in_place_dry_run_neither_prompts_nor_changes_anything(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->simpleSpec());

        // confirmer would say "no", but dry-run must not even ask
        (new MigrateCommand())->run(new Input([$source], dryRun: true, inPlace: true), $this->output, $this->confirmer(false));

        self::assertFileExists($source);
        self::assertFileDoesNotExist($this->dir . '/Calculator.spec.php');
    }

    #[Test]
    public function in_place_and_output_dir_are_mutually_exclusive(): void
    {
        $source = $this->writeLegacySpec('CalculatorSpec.php', $this->simpleSpec());

        $status = (new MigrateCommand())->run(
            new Input([$source], outputDir: $this->dir . '/out', inPlace: true),
            $this->output,
            $this->confirmer(true),
        );

        self::assertSame(1, $status);
        self::assertStringContainsString('cannot be used together', $this->display());
    }
}
