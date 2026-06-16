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

use PhpParser\ParserFactory;
use PhpSpec\Migrate\Converter\SpecConverter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SpecConverterTest extends TestCase
{
    private function convert(string $php): string
    {
        return (new SpecConverter())->convert($php)->code();
    }

    /**
     * Wraps the given class body (let/it methods) in a minimal legacy spec for App\Calculator.
     */
    private function buildSpec(string $methods): string
    {
        return "<?php\n"
            . "namespace spec\\App;\n"
            . "use App\\Calculator;\n"
            . "use PhpSpec\\ObjectBehavior;\n"
            . "use Prophecy\\Argument;\n"
            . "class CalculatorSpec extends ObjectBehavior\n{\n"
            . $methods
            . "\n}\n";
    }

    private function convertSpec(string $methods): string
    {
        return $this->convert($this->buildSpec($methods));
    }

    private static function assertContainsNormalized(string $needle, string $haystack): void
    {
        $normalize = static fn (string $s): string => trim(preg_replace('/\s+/', ' ', $s) ?? '');

        self::assertStringContainsString(
            $normalize($needle),
            $normalize($haystack),
            "Expected converted code to contain:\n$needle\n\nActual:\n$haystack",
        );
    }

    private static function assertValidPhp(string $php): void
    {
        $parser = (new ParserFactory())->createForHostVersion();
        $parser->parse($php); // throws on syntax error

        self::assertTrue(true);
    }

    #[Test]
    public function it_converts_a_minimal_object_behavior_spec_into_a_describe_block(): void
    {
        $code = $this->convert(<<<'PHP'
            <?php

            namespace spec\App;

            use App\Calculator;
            use PhpSpec\ObjectBehavior;

            class CalculatorSpec extends ObjectBehavior
            {
                function it_is_initializable()
                {
                    $this->shouldHaveType(Calculator::class);
                }
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized('describe(Calculator::class, function () {', $code);
        self::assertContainsNormalized('it("is initializable", function () {', $code);
        self::assertContainsNormalized('expect($this->calculator)->toBeAnInstanceOf(Calculator::class);', $code);

        self::assertStringNotContainsString('ObjectBehavior', $code);
        self::assertStringNotContainsString('namespace spec', $code);
        self::assertStringNotContainsString('class CalculatorSpec', $code);
    }

    #[Test]
    public function it_separates_the_php_tag_and_imports_from_the_describe_block(): void
    {
        $code = $this->convert(<<<'PHP'
            <?php

            namespace spec\App;

            use App\Calculator;
            use PhpSpec\ObjectBehavior;

            class CalculatorSpec extends ObjectBehavior
            {
                function it_is_initializable()
                {
                    $this->shouldHaveType(Calculator::class);
                }
            }
            PHP);

        self::assertStringStartsWith("<?php\n\n", $code);
        self::assertStringContainsString(";\n\ndescribe(", $code);
    }

    #[Test]
    public function it_emits_a_default_subject_let_when_there_is_no_let_method(): void
    {
        $code = $this->convert(<<<'PHP'
            <?php

            namespace spec\App;

            use App\Calculator;
            use PhpSpec\ObjectBehavior;

            class CalculatorSpec extends ObjectBehavior
            {
                function it_is_initializable()
                {
                    $this->shouldHaveType(Calculator::class);
                }
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized("let('calculator', fn() => new Calculator());", $code);
    }

    #[Test]
    public function it_builds_the_subject_let_from_be_constructed_with(): void
    {
        $code = $this->convert(<<<'PHP'
            <?php

            namespace spec\App;

            use App\Calculator;
            use PhpSpec\ObjectBehavior;

            class CalculatorSpec extends ObjectBehavior
            {
                function let(\DateTime $date)
                {
                    $this->beConstructedWith($date);
                }

                function it_sums_two_numbers()
                {
                    $this->sum(1, 2)->shouldReturn(3);
                }
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized("let('calculator', fn(\\DateTime \$date) => new Calculator(\$date));", $code);
        self::assertContainsNormalized('it("sums two numbers", function () {', $code);
        self::assertContainsNormalized('expect($this->calculator->sum(1, 2))->toBe(3);', $code);
    }

    #[Test]
    public function it_builds_the_subject_let_from_be_constructed_through(): void
    {
        $code = $this->convert(<<<'PHP'
            <?php

            namespace spec\App;

            use App\Calculator;
            use PhpSpec\ObjectBehavior;

            class CalculatorSpec extends ObjectBehavior
            {
                function let(\DateTime $date)
                {
                    $this->beConstructedThrough('create', [$date]);
                }

                function it_is_initializable()
                {
                    $this->shouldHaveType(Calculator::class);
                }
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized("let('calculator', fn(\\DateTime \$date) => Calculator::create(\$date));", $code);
    }

    #[Test]
    public function it_translates_will_return_stubbing_into_allow_to_return(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function let(\App\Repo $repo) { $this->beConstructedWith($repo); }
            function it_looks_up_a_name(\App\Repo $repo)
            {
                $repo->find(1)->willReturn('Alice');
                $this->lookup(1)->shouldReturn('Alice');
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized("allow(\$repo->find(1))->toReturn('Alice');", $code);
        self::assertContainsNormalized("expect(\$this->calculator->lookup(1))->toBe('Alice');", $code);
    }

    #[Test]
    public function it_translates_will_throw_into_allow_to_throw(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function it_blows_up(\App\Repo $repo)
            {
                $repo->find(999)->willThrow(new \RuntimeException('nope'));
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized("allow(\$repo->find(999))->toThrow(new \\RuntimeException('nope'));", $code);
    }

    #[Test]
    public function it_translates_prophecy_argument_matchers(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function it_matches_arguments(\App\Repo $repo)
            {
                $repo->any(Argument::any())->willReturn(1);
                $repo->typed(Argument::type('string'))->willReturn(2);
                $repo->rest(Argument::cetera())->willReturn(3);
                $repo->exactly(Argument::exact($user))->willReturn(4);
                $repo->predicate(Argument::that(fn($x) => true))->willReturn(5);
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized('allow($repo->any(any()))->toReturn(1);', $code);
        self::assertContainsNormalized("allow(\$repo->typed(type('string')))->toReturn(2);", $code);
        self::assertContainsNormalized('allow($repo->rest(cetera()))->toReturn(3);', $code);
        self::assertContainsNormalized('allow($repo->exactly($user))->toReturn(4);', $code);
        self::assertContainsNormalized('allow($repo->predicate(callback(fn($x) => true)))->toReturn(5);', $code);
    }

    #[Test]
    public function it_translates_should_be_called_into_an_expectation(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function it_notifies(\App\Mailer $mailer)
            {
                $mailer->send('hi')->shouldBeCalled();
                $mailer->skip()->shouldNotBeCalled();
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized("expect(\$mailer->send('hi'))->toBeCalled();", $code);
        self::assertContainsNormalized('expect($mailer->skip())->not()->toBeCalled();', $code);
    }

    #[Test]
    public function it_translates_should_throw_during_a_method_call(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function it_rejects_bad_input()
            {
                $this->shouldThrow(\InvalidArgumentException::class)->during('process', [null]);
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized(
            'expect(fn() => $this->calculator->process(null))->toThrow(\InvalidArgumentException::class);',
            $code,
        );
    }

    #[Test]
    public function it_translates_should_throw_during_a_magic_method(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function it_complains_if_class_does_not_exist()
            {
                $this->shouldThrow(\RuntimeException::class)->duringInstantiate('NonExistingClass');
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized(
            "expect(fn() => \$this->calculator->instantiate('NonExistingClass'))->toThrow(\\RuntimeException::class);",
            $code,
        );
    }

    #[Test]
    public function it_translates_should_throw_during_construction(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function it_requires_a_name()
            {
                $this->shouldThrow(\InvalidArgumentException::class)->during('__construct', ['']);
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized(
            "expect(fn() => new Calculator(''))->toThrow(\\InvalidArgumentException::class);",
            $code,
        );
    }

    #[Test]
    public function it_extracts_class_and_message_from_a_thrown_exception_instance(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function it_throws_with_a_message()
            {
                $this->shouldThrow(new \RuntimeException('boom'))->during('go', []);
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized(
            "expect(fn() => \$this->calculator->go())->toThrow(\\RuntimeException::class, 'boom');",
            $code,
        );
    }

    #[Test]
    public function it_translates_get_matchers_into_add_matcher_calls(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function it_is_positive()
            {
                $this->shouldBePositive();
            }

            function getMatchers(): array
            {
                return [
                    'bePositive' => function ($subject) {
                        return $subject->getTotal() > 0;
                    },
                    'total' => function ($subject, $total) {
                        return $subject->getTotal() === $total;
                    },
                ];
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized("addMatcher('toBePositive', function (\$subject) {", $code);
        self::assertContainsNormalized('return $subject->getTotal() > 0;', $code);
        self::assertContainsNormalized("addMatcher('toTotal', function (\$subject, \$total) {", $code);
        // the example using the custom matcher becomes an expectation on the subject
        self::assertContainsNormalized('expect($this->calculator)->toBePositive();', $code);
    }

    #[Test]
    public function it_reassigns_the_subject_for_in_example_construction(): void
    {
        $code = $this->convertSpec(<<<'PHP'
            function it_can_be_built_at_runtime()
            {
                $this->beConstructedWith('a', 'b');
                $this->shouldHaveType(Calculator::class);
            }

            function it_can_be_built_through_a_factory()
            {
                $this->beConstructedThrough('create', ['x']);
                $this->shouldHaveType(Calculator::class);
            }
            PHP);

        self::assertValidPhp($code);
        self::assertContainsNormalized("\$this->calculator = new Calculator('a', 'b');", $code);
        self::assertContainsNormalized("\$this->calculator = Calculator::create('x');", $code);
    }

    #[Test]
    public function it_reports_an_issue_for_unsupported_prophecy_calls(): void
    {
        $result = (new SpecConverter())->convert($this->buildSpec(<<<'PHP'
            function it_uses_an_unsupported_stub(\App\Repo $repo)
            {
                $repo->find(1)->will(fn() => 1);
            }
            PHP));

        self::assertTrue($result->hasIssues());
        self::assertStringContainsString('will(', implode("\n", $result->issues()));
    }

    #[Test]
    public function it_extracts_private_helper_methods_into_top_level_functions(): void
    {
        $result = (new SpecConverter())->convert($this->buildSpec(<<<'PHP'
            function it_does_something()
            {
                $this->shouldHaveType(Calculator::class);
            }

            private function helper()
            {
                return 42;
            }
            PHP));

        $code = $result->code();
        self::assertValidPhp($code);
        // the helper becomes a free function placed after the describe block
        self::assertContainsNormalized('function helper()', $code);
        self::assertContainsNormalized('return 42;', $code);
        self::assertGreaterThan(strpos($code, 'describe('), strpos($code, 'function helper('));
        // it is no longer a blocking issue, but it is noted
        self::assertFalse($result->hasIssues());
        self::assertStringContainsString('helper()', implode("\n", $result->notes()));
    }

    #[Test]
    public function it_replaces_unknown_argument_matchers_with_any(): void
    {
        $result = (new SpecConverter())->convert($this->buildSpec(<<<'PHP'
            function it_matches(\App\Repo $repo)
            {
                $repo->find(Argument::containingString('x'))->willReturn(1);
            }
            PHP));

        $code = $result->code();
        self::assertValidPhp($code);
        self::assertContainsNormalized('allow($repo->find(any()))->toReturn(1);', $code);
        // lossy fallback => not blocking, but noted
        self::assertFalse($result->hasIssues());
        self::assertStringContainsString('containingString', implode("\n", $result->notes()));
    }

    #[Test]
    public function it_annotates_unconverted_code_with_todo_only_in_try_hard_mode(): void
    {
        $spec = $this->buildSpec(<<<'PHP'
            function it_uses_an_unsupported_stub(\App\Repo $repo)
            {
                $repo->find(1)->will(fn() => 1);
            }
            PHP);

        $default = (new SpecConverter())->convert($spec);
        $tryHard = (new SpecConverter())->convert($spec, true);

        self::assertStringNotContainsString('TODO', $default->code());
        self::assertStringContainsString('TODO', $tryHard->code());
    }
}
