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

namespace PhpSpec\Migrate\Naming;

/**
 * Turns a legacy phpspec example method name into a human-readable title.
 *
 * Legacy specs name their examples with snake_cased methods prefixed by `it_`
 * (for example `it_is_initializable`). The new phpspec 9 DSL instead takes the
 * title as a string argument to `it()` (for example `it("is initializable", ...)`),
 * so this helper performs that one-way name-to-sentence conversion.
 */
final class ExampleName
{
    /**
     * Converts a legacy example method name into its phpspec 9 title.
     *
     * The leading `it_` prefix is removed and remaining underscores are turned
     * into spaces, e.g. `it_is_initializable` becomes `is initializable`.
     *
     * @param string $method the legacy example method name
     *
     * @return string the human-readable title for use with `it("...")`
     */
    public static function fromMethod(string $method): string
    {
        $withoutPrefix = preg_replace('/^it_/', '', $method);

        return str_replace('_', ' ', $withoutPrefix);
    }
}
