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
 * Immutable, parsed representation of the command-line input.
 *
 * Produced by {@see ArgvParser} from the raw argument vector and consumed by
 * {@see MigrateCommand}. Keeping it a plain value object lets tests drive the
 * command directly, without going through argv parsing.
 */
final class Input
{
    /**
     * @param string[]    $paths     the spec files or directories to convert
     * @param bool        $tryHard   convert files with unconvertible constructs anyway (with `// TODO`)
     * @param bool        $dryRun    report what would happen without writing any files
     * @param bool        $force     overwrite an existing target `.spec.php` file
     * @param bool        $quiet     suppress the report output
     * @param string|null $outputDir write the converted tree under this root (mirroring the
     *                              relative source paths) instead of next to each source
     * @param bool        $inPlace   replace each source with its `.spec.php` form and delete
     *                              the original (after confirmation); mutually exclusive with $outputDir
     */
    public function __construct(
        public readonly array $paths,
        public readonly bool $tryHard = false,
        public readonly bool $dryRun = false,
        public readonly bool $force = false,
        public readonly bool $quiet = false,
        public readonly ?string $outputDir = null,
        public readonly bool $inPlace = false,
    ) {
    }
}
