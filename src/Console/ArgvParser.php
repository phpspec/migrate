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
 * Parses a raw argument vector into an {@see Input} value object.
 *
 * Recognised options are mapped to flags; every other (non-option) token is
 * treated as a path. Unrecognised options are ignored so that meta-options such
 * as `--help`/`--version`, handled by {@see Application}, do not become paths.
 */
final class ArgvParser
{
    /**
     * Parses the given argument tokens (excluding the script name).
     *
     * @param string[] $args the argument tokens to parse
     *
     * @return Input the parsed input
     */
    public static function parse(array $args): Input
    {
        $paths = [];
        $tryHard = false;
        $dryRun = false;
        $force = false;
        $quiet = false;
        $outputDir = null;
        $inPlace = false;

        $expectOutputDir = false;

        foreach ($args as $arg) {
            if ($expectOutputDir) {
                $outputDir = $arg;
                $expectOutputDir = false;
            } elseif ($arg === '--try-hard') {
                $tryHard = true;
            } elseif ($arg === '--dry-run') {
                $dryRun = true;
            } elseif ($arg === '--force' || $arg === '-f') {
                $force = true;
            } elseif ($arg === '--quiet' || $arg === '-q') {
                $quiet = true;
            } elseif ($arg === '--in-place') {
                $inPlace = true;
            } elseif ($arg === '--output-dir') {
                $expectOutputDir = true;
            } elseif (str_starts_with($arg, '--output-dir=')) {
                $outputDir = substr($arg, strlen('--output-dir='));
            } elseif (!str_starts_with($arg, '-')) {
                $paths[] = $arg;
            }
        }

        return new Input($paths, $tryHard, $dryRun, $force, $quiet, $outputDir, $inPlace);
    }
}
