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
 * Minimal line-oriented writer around a stream resource.
 *
 * Wrapping a stream (rather than calling `echo`) keeps output testable: tests pass
 * an in-memory stream and read back what was written. The production entry point
 * passes `STDOUT`.
 */
final class Output
{
    /**
     * @param resource $stream the writable stream to emit lines to (e.g. STDOUT)
     */
    public function __construct(private $stream)
    {
    }

    /**
     * Writes a line followed by a newline.
     *
     * @param string $line the text to write (empty for a blank line)
     */
    public function writeln(string $line = ''): void
    {
        fwrite($this->stream, $line . "\n");
    }
}
