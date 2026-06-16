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
 * Translates legacy phpspec matcher method names into phpspec 9 expectation matchers.
 *
 * Legacy specs assert with `should*` methods (`shouldReturn`, `shouldHaveType`,
 * `shouldNotBeCalled`, ...). phpspec 9 uses `expect()->to*()` matchers, with
 * negation expressed via `->not()`.
 *
 * Most matchers follow the regular `should(Not)Foo -> [not()]->toFoo` convention,
 * so only the irregular ones need an explicit entry in {@see self::OVERRIDES}.
 */
final class MatcherMap
{
    /**
     * Irregular mappings, keyed by the legacy matcher stem (the name without its
     * `should`/`shouldNot` prefix) and valued by the new matcher name.
     *
     * @var array<string, string>
     */
    private const OVERRIDES = [
        'Return' => 'toBe',
        'Be' => 'toBe',
        'Equal' => 'toBe',
        'BeEqualTo' => 'toBe',
        'HaveType' => 'toBeAnInstanceOf',
        'Implement' => 'toBeAnInstanceOf',
        'ReturnAnInstanceOf' => 'toBeAnInstanceOf',
        // legacy "shouldNotBeenCalled" (grammatically odd alias of shouldHaveBeenCalled)
        'BeenCalled' => 'toBeCalled',
    ];

    /**
     * Translates a single legacy matcher name into its phpspec 9 equivalent.
     *
     * The `shouldNot` prefix sets the negation flag; the remaining stem is mapped
     * through {@see self::OVERRIDES} when irregular, otherwise the regular
     * `to` + stem convention is applied (e.g. `shouldHaveCount` -> `toHaveCount`).
     *
     * @param string $legacyMatcher the legacy matcher method name (e.g. `shouldNotReturn`)
     *
     * @return MatcherCall the resolved matcher name and negation flag
     */
    public static function translate(string $legacyMatcher): MatcherCall
    {
        $negated = str_starts_with($legacyMatcher, 'shouldNot');

        $stem = $negated
            ? substr($legacyMatcher, strlen('shouldNot'))
            : substr($legacyMatcher, strlen('should'));

        $name = self::OVERRIDES[$stem] ?? 'to' . $stem;

        return new MatcherCall($name, $negated);
    }
}
