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

namespace PhpSpec\Migrate\Tests\Naming;

use PhpSpec\Migrate\Naming\ExampleName;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ExampleNameTest extends TestCase
{
    #[Test]
    public function it_strips_the_it_prefix_and_turns_snake_case_into_a_sentence(): void
    {
        self::assertSame(
            'is initializable',
            ExampleName::fromMethod('it_is_initializable'),
        );
    }
}
