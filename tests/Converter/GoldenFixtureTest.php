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

namespace PhpSpec\Migrate\Tests\Converter;

use PhpSpec\Migrate\Converter\SpecConverter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end regression guard: a realistic legacy spec must convert byte-for-byte
 * to the committed golden file. Regenerate the golden file deliberately if the
 * canonical output ever changes.
 */
final class GoldenFixtureTest extends TestCase
{
    #[Test]
    public function it_converts_the_user_service_fixture_to_the_golden_output(): void
    {
        $legacy = (string) file_get_contents(__DIR__ . '/../fixtures/UserServiceSpec.php');
        $expected = (string) file_get_contents(__DIR__ . '/../fixtures/UserService.spec.php');

        $actual = (new SpecConverter())->convert($legacy)->code();

        self::assertSame($expected, $actual);
    }
}
