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

namespace PhpSpec\Migrate\Tests\Console;

use PhpSpec\Migrate\Console\ArgvParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ArgvParserTest extends TestCase
{
    #[Test]
    public function it_collects_paths_and_long_options(): void
    {
        $input = ArgvParser::parse(['spec/', 'other/', '--try-hard', '--dry-run']);

        self::assertSame(['spec/', 'other/'], $input->paths);
        self::assertTrue($input->tryHard);
        self::assertTrue($input->dryRun);
        self::assertFalse($input->force);
        self::assertFalse($input->quiet);
    }

    #[Test]
    public function it_understands_short_options(): void
    {
        $input = ArgvParser::parse(['-f', '-q', 'a.php', 'b.php']);

        self::assertSame(['a.php', 'b.php'], $input->paths);
        self::assertTrue($input->force);
        self::assertTrue($input->quiet);
    }

    #[Test]
    public function it_defaults_all_flags_to_false_and_no_paths(): void
    {
        $input = ArgvParser::parse([]);

        self::assertSame([], $input->paths);
        self::assertFalse($input->tryHard);
        self::assertFalse($input->dryRun);
        self::assertFalse($input->force);
        self::assertFalse($input->quiet);
        self::assertNull($input->outputDir);
        self::assertFalse($input->inPlace);
    }

    #[Test]
    public function it_parses_output_dir_with_an_equals_sign(): void
    {
        $input = ArgvParser::parse(['--output-dir=build/spec', 'spec/']);

        self::assertSame('build/spec', $input->outputDir);
        self::assertSame(['spec/'], $input->paths);
    }

    #[Test]
    public function it_parses_output_dir_as_a_separate_token(): void
    {
        $input = ArgvParser::parse(['--output-dir', 'build/spec', 'spec/']);

        self::assertSame('build/spec', $input->outputDir);
        self::assertSame(['spec/'], $input->paths);
    }

    #[Test]
    public function it_parses_in_place(): void
    {
        $input = ArgvParser::parse(['--in-place', 'spec/']);

        self::assertTrue($input->inPlace);
        self::assertSame(['spec/'], $input->paths);
    }
}
