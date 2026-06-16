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
 * Default {@see Confirmer} that prompts on a stream and reads the answer from another.
 *
 * The prompt suffix and the meaning of an empty (Enter-only) answer follow the
 * `$default` passed to {@see self::confirm()}: `[Y/n]` for {@see Confirmer::Y} and
 * `[y/N]` for {@see Confirmer::N}. Streams are injectable for testing; they default
 * to STDOUT/STDIN.
 */
final class StdinConfirmer implements Confirmer
{
    /** @var resource */
    private $in;

    /** @var resource */
    private $out;

    /**
     * @param resource|null $in  the stream to read the answer from (defaults to STDIN)
     * @param resource|null $out the stream to write the prompt to (defaults to STDOUT)
     */
    public function __construct($in = null, $out = null)
    {
        $this->in = $in ?? \STDIN;
        $this->out = $out ?? \STDOUT;
    }

    /**
     * Prompts on the output stream and reads a yes/no answer from the input stream.
     *
     * An empty (Enter-only) answer, or end-of-input, resolves to $default; otherwise
     * only "y"/"yes" mean yes.
     *
     * @param string $question the question to present
     * @param string $default  the default answer, {@see Confirmer::Y} or {@see Confirmer::N}
     *
     * @return bool true when the user confirms
     */
    public function confirm(string $question, string $default = self::Y): bool
    {
        $defaultsToYes = $default === self::Y;

        fwrite($this->out, $question . ' ' . ($defaultsToYes ? '[Y/n]' : '[y/N]') . ' ');

        $line = fgets($this->in);
        if ($line === false) {
            return $defaultsToYes;
        }

        $answer = strtolower(trim($line));
        if ($answer === '') {
            return $defaultsToYes;
        }

        return $answer === 'y' || $answer === 'yes';
    }
}
