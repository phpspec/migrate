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

use PhpSpec\Migrate\Naming\SpecTarget;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SpecTargetTest extends TestCase
{
    #[Test]
    public function it_derives_the_class_under_test_by_dropping_the_spec_namespace_and_suffix(): void
    {
        $target = SpecTarget::fromSpec('spec\\App\\Service', 'OrderProcessorSpec');

        self::assertSame('App\\Service\\OrderProcessor', $target->classFqcn());
        self::assertSame('OrderProcessor', $target->shortName());
        self::assertSame('orderProcessor', $target->subjectProperty());
    }

    #[Test]
    public function it_handles_a_spec_in_the_root_spec_namespace(): void
    {
        $target = SpecTarget::fromSpec('spec', 'CalculatorSpec');

        self::assertSame('Calculator', $target->classFqcn());
        self::assertSame('Calculator', $target->shortName());
        self::assertSame('calculator', $target->subjectProperty());
    }

    #[Test]
    public function it_leaves_namespaces_that_do_not_start_with_spec_untouched(): void
    {
        $target = SpecTarget::fromSpec('App\\Spec', 'CalculatorSpec');

        self::assertSame('App\\Spec\\Calculator', $target->classFqcn());
    }
}
