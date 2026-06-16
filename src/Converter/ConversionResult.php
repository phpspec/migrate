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

namespace PhpSpec\Migrate\Converter;

/**
 * Immutable outcome of converting a single legacy spec file.
 *
 * It bundles the generated phpspec 9 source code with two lists:
 *
 *  - **issues**: blocking — constructs that could not be converted at all (e.g. an
 *    unsupported Prophecy stub). Callers skip the file by default; `--try-hard`
 *    converts it anyway, leaving the construct in place with a `// TODO` marker.
 *  - **notes**: non-blocking — workarounds that were applied but are lossy or worth
 *    a glance (e.g. a helper method extracted to a function, or an unknown argument
 *    matcher replaced with any()). The file is always written; the notes are reported.
 */
final class ConversionResult
{
    /**
     * @param string       $code   the generated phpspec 9 source code, or an empty
     *                             string when the input was not a convertible spec
     * @param list<string> $issues blocking issues that prevent a confident conversion
     * @param list<string> $notes  non-blocking notes about applied workarounds
     */
    public function __construct(
        private readonly string $code,
        private readonly array $issues = [],
        private readonly array $notes = [],
    ) {
    }

    /**
     * Returns the generated phpspec 9 source code.
     *
     * @return string the converted code, or an empty string when nothing was converted
     */
    public function code(): string
    {
        return $this->code;
    }

    /**
     * Returns the issues encountered during conversion.
     *
     * @return list<string> the list of human-readable issue descriptions
     */
    public function issues(): array
    {
        return $this->issues;
    }

    /**
     * Returns the non-blocking notes about applied workarounds.
     *
     * @return list<string> the list of human-readable note descriptions
     */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * Indicates whether any blocking issues were encountered.
     *
     * @return bool true when at least one blocking issue was recorded
     */
    public function hasIssues(): bool
    {
        return $this->issues !== [];
    }
}
