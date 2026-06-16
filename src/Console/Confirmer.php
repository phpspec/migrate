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
 * Asks the user a yes/no question.
 *
 * Abstracting confirmation behind an interface keeps the destructive `--in-place`
 * flow testable: tests inject a stub that answers without touching STDIN, while
 * the entry point uses {@see StdinConfirmer}.
 */
interface Confirmer
{
    /** Default answer "yes" (used when the user just presses Enter). */
    public const Y = 'y';

    /** Default answer "no" (used when the user just presses Enter). */
    public const N = 'n';

    /**
     * Asks a yes/no question and returns the user's answer.
     *
     * The $default determines the answer for an empty (Enter-only) response and how
     * the prompt is rendered (`[Y/n]` vs `[y/N]`). It defaults to {@see self::Y};
     * pass {@see self::N} for destructive actions that should require an explicit yes.
     *
     * @param string $question the question to present (without the yes/no suffix)
     * @param string $default  the default answer, {@see self::Y} or {@see self::N}
     *
     * @return bool true when the user confirms
     */
    public function confirm(string $question, string $default = self::Y): bool;
}
