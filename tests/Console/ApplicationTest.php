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

use PhpSpec\Migrate\Console\Application;
use PhpSpec\Migrate\Console\Output;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    /** @var resource */
    private $stream;

    private Output $output;

    protected function setUp(): void
    {
        $this->stream = fopen('php://memory', 'r+');
        $this->output = new Output($this->stream);
    }

    private function display(): string
    {
        rewind($this->stream);

        return (string) stream_get_contents($this->stream);
    }

    #[Test]
    public function it_prints_the_version(): void
    {
        $status = (new Application('phpspec-migrate', '1.2.3'))->run(['bin', '--version'], $this->output);

        self::assertSame(0, $status);
        self::assertStringContainsString('phpspec-migrate 1.2.3', $this->display());
    }

    #[Test]
    public function it_prints_usage_for_help(): void
    {
        $status = (new Application('phpspec-migrate', '1.0.0'))->run(['bin', '--help'], $this->output);

        $display = $this->display();
        self::assertSame(0, $status);
        self::assertStringContainsString('Usage', $display);
        self::assertStringContainsString('--try-hard', $display);
        // the help must make the (automatic, co-located) destination clear
        self::assertStringContainsString('.spec.php', $display);
        self::assertStringContainsString('Examples:', $display);
        self::assertStringContainsString('--output-dir', $display);
        self::assertStringContainsString('--in-place', $display);
    }

    #[Test]
    public function it_prints_usage_and_fails_when_no_paths_are_given(): void
    {
        $status = (new Application('phpspec-migrate', '1.0.0'))->run(['bin'], $this->output);

        self::assertSame(1, $status);
        self::assertStringContainsString('Usage', $this->display());
    }
}
