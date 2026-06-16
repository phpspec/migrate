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
use PhpSpec\Migrate\Console\StdinConfirmer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class StdinConfirmerTest extends TestCase
{
    /**
     * @return resource
     */
    private function stream(string $contents = '')
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        return $stream;
    }

    private function confirmWith(string $answer, string $default = Confirmer::Y): bool
    {
        return (new StdinConfirmer($this->stream($answer), $this->stream()))->confirm('Continue?', $default);
    }

    #[Test]
    public function an_empty_answer_uses_the_default(): void
    {
        self::assertTrue($this->confirmWith("\n"));                 // default is Yes
        self::assertTrue($this->confirmWith("\n", Confirmer::Y));
        self::assertFalse($this->confirmWith("\n", Confirmer::N));  // overridden to No
        self::assertFalse($this->confirmWith('', Confirmer::N));
    }

    #[Test]
    public function explicit_yes_is_always_yes(): void
    {
        self::assertTrue($this->confirmWith("y\n", Confirmer::N));
        self::assertTrue($this->confirmWith("Y\n", Confirmer::N));
        self::assertTrue($this->confirmWith("yes\n", Confirmer::N));
    }

    #[Test]
    public function explicit_no_is_always_no(): void
    {
        self::assertFalse($this->confirmWith("n\n", Confirmer::Y));
        self::assertFalse($this->confirmWith("nope\n", Confirmer::Y));
    }

    #[Test]
    public function the_prompt_reflects_the_default(): void
    {
        self::assertStringContainsString('[Y/n]', $this->promptFor(Confirmer::Y));
        self::assertStringContainsString('[y/N]', $this->promptFor(Confirmer::N));
    }

    private function promptFor(string $default): string
    {
        $out = $this->stream();
        (new StdinConfirmer($this->stream("y\n"), $out))->confirm('Continue?', $default);

        rewind($out);

        return (string) stream_get_contents($out);
    }
}
