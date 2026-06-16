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
 * A discovered legacy spec file together with its path relative to the input root.
 *
 * The relative path is what `--output-dir` uses to mirror the source tree: for a
 * file found under the directory argument `spec/`, the relative path is everything
 * below `spec/` (e.g. `App/CalculatorSpec.php`); for a file passed directly, it is
 * just the file's basename.
 */
final class SpecFile
{
    /**
     * @param string $source       the absolute or given path to the source spec file
     * @param string $relativePath the path relative to the input root it was found under
     */
    public function __construct(
        public readonly string $source,
        public readonly string $relativePath,
    ) {
    }
}
