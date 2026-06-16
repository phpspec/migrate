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

namespace PhpSpec\Migrate\Tests\Matcher;

use PhpSpec\Migrate\Matcher\MatcherMap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MatcherMapTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function translations(): iterable
    {
        // identity / equality aliases all collapse to toBe (===)
        yield 'shouldReturn'   => ['shouldReturn', 'toBe', false];
        yield 'shouldBe'       => ['shouldBe', 'toBe', false];
        yield 'shouldEqual'    => ['shouldEqual', 'toBe', false];
        yield 'shouldBeEqualTo' => ['shouldBeEqualTo', 'toBe', false];

        // loose equality
        yield 'shouldBeLike'   => ['shouldBeLike', 'toBeLike', false];

        // type matchers
        yield 'shouldHaveType'         => ['shouldHaveType', 'toBeAnInstanceOf', false];
        yield 'shouldImplement'        => ['shouldImplement', 'toBeAnInstanceOf', false];
        yield 'shouldBeAnInstanceOf'   => ['shouldBeAnInstanceOf', 'toBeAnInstanceOf', false];
        yield 'shouldReturnAnInstanceOf' => ['shouldReturnAnInstanceOf', 'toBeAnInstanceOf', false];

        // generic should -> to passthrough
        yield 'shouldHaveCount' => ['shouldHaveCount', 'toHaveCount', false];
        yield 'shouldContain'   => ['shouldContain', 'toContain', false];
        yield 'shouldBePositive' => ['shouldBePositive', 'toBePositive', false];
        yield 'shouldHaveBeenCalled' => ['shouldHaveBeenCalled', 'toHaveBeenCalled', false];
        yield 'shouldBeCalled'  => ['shouldBeCalled', 'toBeCalled', false];

        // negations
        yield 'shouldNotReturn' => ['shouldNotReturn', 'toBe', true];
        yield 'shouldNotBe'     => ['shouldNotBe', 'toBe', true];
        yield 'shouldNotBeLike' => ['shouldNotBeLike', 'toBeLike', true];
        yield 'shouldNotHaveType' => ['shouldNotHaveType', 'toBeAnInstanceOf', true];
        yield 'shouldNotBeCalled' => ['shouldNotBeCalled', 'toBeCalled', true];
        yield 'shouldNotBeenCalled' => ['shouldNotBeenCalled', 'toBeCalled', true];
        yield 'shouldNotHaveBeenCalled' => ['shouldNotHaveBeenCalled', 'toHaveBeenCalled', true];
        yield 'shouldNotHaveCount' => ['shouldNotHaveCount', 'toHaveCount', true];
    }

    #[Test]
    #[DataProvider('translations')]
    public function it_translates_legacy_matcher_names(string $legacy, string $expectedName, bool $expectedNegated): void
    {
        $call = MatcherMap::translate($legacy);

        self::assertSame($expectedName, $call->name());
        self::assertSame($expectedNegated, $call->isNegated());
    }
}
