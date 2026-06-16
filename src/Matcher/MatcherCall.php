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

namespace PhpSpec\Migrate\Matcher;

/**
 * Immutable result of translating a legacy `should*` matcher.
 *
 * It carries the new phpspec 9 matcher name (for example `toBe`) together with a
 * flag indicating whether the expectation must be wrapped in `->not()` to express
 * a negative matcher (for example the legacy `shouldNotReturn`).
 */
final class MatcherCall
{
    /**
     * @param string $name    the new phpspec 9 matcher name (e.g. `toBe`)
     * @param bool   $negated whether the matcher must be negated with `->not()`
     */
    public function __construct(
        private readonly string $name,
        private readonly bool $negated,
    ) {
    }

    /**
     * Returns the new phpspec 9 matcher name.
     *
     * @return string the matcher name, e.g. `toBe` or `toBeAnInstanceOf`
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * Indicates whether the matcher should be negated.
     *
     * @return bool true when the expectation must use `->not()`
     */
    public function isNegated(): bool
    {
        return $this->negated;
    }
}
