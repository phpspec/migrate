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

use PhpParser\Comment;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Expression;
use PhpSpec\Migrate\Matcher\MatcherMap;

/**
 * Rewrites the statements inside a legacy example body into phpspec 9 form.
 *
 * The transformer works at the expression level and applies, recursively:
 *
 *  - `$this->method()`                     => `$this->subject->method()`
 *  - `<expr>->shouldMatcher(args)`         => `expect(<expr>)->toMatcher(args)`
 *  - `$dep->m()->willReturn(v)`            => `allow($dep->m())->toReturn(v)`
 *  - `$this->beConstructedWith(a)`         => `$this->subject = new Class(a)`
 *  - `$this->shouldThrow(E)->during(...)`  => `expect(fn() => ...)->toThrow(E::class)`
 *  - `Argument::any()` / `type()` / ...    => `any()` / `type()` / ...
 *
 * Constructs it cannot translate with confidence are left unchanged and recorded
 * as issues (optionally annotated in-place with `// TODO` comments).
 */
final class ExpressionTransformer
{
    /**
     * Blocking issues: constructs that could not be converted.
     *
     * @var list<string>
     */
    private array $issues = [];

    /**
     * Non-blocking notes: lossy workarounds that were applied.
     *
     * @var list<string>
     */
    private array $notes = [];

    /**
     * @param string $subject   the property name holding the subject (e.g. `calculator`)
     * @param string $className  the short name of the class-under-test (e.g. `Calculator`)
     * @param bool   $annotate   when true, statements that triggered an issue are
     *                          prefixed with a `// TODO [phpspec-migrate]` comment
     */
    public function __construct(
        private readonly string $subject,
        private readonly string $className,
        private readonly bool $annotate = false,
    ) {
    }

    /**
     * Returns the blocking issues recorded while transforming statements.
     *
     * @return list<string> the list of human-readable issue descriptions
     */
    public function issues(): array
    {
        return $this->issues;
    }

    /**
     * Returns the non-blocking notes recorded while transforming statements.
     *
     * @return list<string> the list of human-readable note descriptions
     */
    public function notes(): array
    {
        return $this->notes;
    }

    /**
     * Transforms a list of example-body statements.
     *
     * Each statement is rewritten in turn; when {@see self::$annotate} is enabled and
     * a statement introduces new issues, a `// TODO` comment is attached to it.
     * Non-expression statements are passed through unchanged.
     *
     * @param Stmt[] $stmts the original example-body statements
     *
     * @return Stmt[] the transformed statements
     */
    public function transformStatements(array $stmts): array
    {
        $out = [];
        foreach ($stmts as $stmt) {
            $beforeIssues = count($this->issues);
            $beforeNotes = count($this->notes);

            $new = $stmt instanceof Expression ? new Expression($this->transform($stmt->expr)) : $stmt;

            if ($this->annotate) {
                $added = array_merge(
                    array_slice($this->issues, $beforeIssues),
                    array_slice($this->notes, $beforeNotes),
                );
                if ($added !== []) {
                    $new->setAttribute('comments', [new Comment('// TODO [phpspec-migrate]: ' . implode('; ', $added))]);
                }
            }

            $out[] = $new;
        }

        return $out;
    }

    /**
     * Recursively transforms a single expression into its phpspec 9 equivalent.
     *
     * Dispatches, in order, on: shouldThrow-during chains, in-example construction
     * overrides, `should*` expectations, `willReturn`/`willThrow` stubs, other method
     * calls (rewriting the receiver and arguments) and `Argument::*` static calls.
     *
     * @param Expr $expr the original expression
     *
     * @return Expr the transformed expression (the original node when nothing applies)
     */
    public function transform(Expr $expr): Expr
    {
        if ($this->isThrowDuringCall($expr)) {
            /** @var MethodCall $expr */
            return $this->buildThrowExpectation($expr);
        }

        if ($expr instanceof MethodCall && $expr->name instanceof Identifier && $this->isThis($expr->var)) {
            $reassign = $this->reassignSubject((string) $expr->name, $expr->args);
            if ($reassign !== null) {
                return $reassign;
            }
        }

        if ($expr instanceof MethodCall && $expr->name instanceof Identifier) {
            $name = (string) $expr->name;

            if (str_starts_with($name, 'should')) {
                return $this->buildExpectation($expr, $name);
            }

            if ($name === 'willReturn' || $name === 'willThrow') {
                return $this->buildStub($expr, $name);
            }

            if (str_starts_with($name, 'will')) {
                $this->addIssue("Unsupported Prophecy stub `{$name}()` left unchanged", $expr->getLine());
            }

            return new MethodCall(
                $this->transformReceiver($expr->var),
                $expr->name,
                $this->transformArgs($expr->args),
            );
        }

        if ($expr instanceof StaticCall) {
            return $this->transformStaticCall($expr);
        }

        return $expr;
    }

    /**
     * Turns an in-example construction override into a subject reassignment.
     *
     * `$this->beConstructedWith($a)` becomes `$this->subject = new Class($a)` and
     * `$this->beConstructedThrough('make', [$a])` becomes `$this->subject = Class::make($a)`.
     *
     * @param string                              $name the called method name on `$this`
     * @param array<Arg|Node\VariadicPlaceholder> $args the call arguments
     *
     * @return Assign|null the reassignment expression, or null when not a construction call
     */
    private function reassignSubject(string $name, array $args): ?Assign
    {
        $class = new Name($this->className);

        if ($name === 'beConstructedWith') {
            return new Assign($this->subjectFetch(), Construction::with($class, $this->transformArgs($args)));
        }

        if ($name === 'beConstructedThrough') {
            return new Assign($this->subjectFetch(), Construction::through($class, $args));
        }

        return null;
    }

    /**
     * Tells whether an expression is a `shouldThrow(...)->during*()` chain.
     *
     * @param Expr $expr the expression to inspect
     *
     * @return bool true for `$this->shouldThrow(E)->during...()` / `shouldNotThrow(...)->during...()`
     */
    private function isThrowDuringCall(Expr $expr): bool
    {
        return $expr instanceof MethodCall
            && $expr->name instanceof Identifier
            && str_starts_with((string) $expr->name, 'during')
            && $expr->var instanceof MethodCall
            && $expr->var->name instanceof Identifier
            && in_array((string) $expr->var->name, ['shouldThrow', 'shouldNotThrow'], true);
    }

    /**
     * Builds a `toThrow()` expectation from a shouldThrow-during chain.
     *
     * `$this->shouldThrow(E::class)->during('m', [a])` becomes
     * `expect(fn() => $this->subject->m(a))->toThrow(E::class)`.
     *
     * @param MethodCall $during the outer `during*()` call wrapping the `shouldThrow` call
     *
     * @return Expr the `expect(fn() => ...)->toThrow(...)` expression
     */
    private function buildThrowExpectation(MethodCall $during): Expr
    {
        /** @var MethodCall $should */
        $should = $during->var;
        $negated = (string) $should->name === 'shouldNotThrow';

        [$method, $callArgs, $isConstruction] = $this->resolveDuring($during);

        $callExpr = $isConstruction
            ? new New_(new Name($this->className), $callArgs)
            : new MethodCall($this->subjectFetch(), new Identifier($method), $callArgs);

        $closure = new ArrowFunction(['expr' => $callExpr]);
        $expect = new FuncCall(new Name('expect'), [new Arg($closure)]);
        $base = $negated ? new MethodCall($expect, new Identifier('not')) : $expect;

        return new MethodCall($base, new Identifier('toThrow'), $this->throwArguments($should->args));
    }

    /**
     * Resolves the method, call arguments and construction flag of a `during*()` call.
     *
     * Handles both `during('method', [args])` and the magic `duringMethod(args)` forms,
     * treating `__construct` / `instantiation` as construction.
     *
     * @param MethodCall $during the `during*()` call
     *
     * @return array{string, array<Arg|Node\VariadicPlaceholder>, bool} the method name,
     *                                                                  call arguments and
     *                                                                  whether it constructs
     */
    private function resolveDuring(MethodCall $during): array
    {
        $name = (string) $during->name;

        if ($name === 'during') {
            $method = ($during->args[0] ?? null) instanceof Arg && $during->args[0]->value instanceof String_
                ? $during->args[0]->value->value
                : '';

            $callArgs = ($during->args[1] ?? null) instanceof Arg && $during->args[1]->value instanceof Array_
                ? $this->arrayToArgs($during->args[1]->value)
                : [];

            return [$method, $callArgs, $method === '__construct'];
        }

        $method = lcfirst(substr($name, strlen('during')));

        return [$method, $this->transformArgs($during->args), $method === 'instantiation'];
    }

    /**
     * Builds the `toThrow()` arguments from the legacy `shouldThrow()` arguments.
     *
     * When the thrown value is a `new E('msg')` instance it is decomposed into
     * `E::class` plus the optional message string; otherwise the arguments are
     * transformed and passed through as-is.
     *
     * @param array<Arg|Node\VariadicPlaceholder> $shouldArgs the original shouldThrow arguments
     *
     * @return array<Arg> the arguments for the `toThrow()` matcher
     */
    private function throwArguments(array $shouldArgs): array
    {
        $first = ($shouldArgs[0] ?? null) instanceof Arg ? $shouldArgs[0]->value : null;

        if ($first instanceof New_ && $first->class instanceof Name) {
            $args = [new Arg(new ClassConstFetch($first->class, new Identifier('class')))];

            if (($first->args[0] ?? null) instanceof Arg && $first->args[0]->value instanceof String_) {
                $args[] = new Arg($first->args[0]->value);
            }

            return $args;
        }

        /** @var array<Arg> $transformed */
        $transformed = $this->transformArgs($shouldArgs);

        return $transformed;
    }

    /**
     * Converts an array literal into a list of (transformed) call arguments.
     *
     * Used to expand the `[args]` array passed to `during('method', [args])`.
     *
     * @param Array_ $array the array literal of call arguments
     *
     * @return array<Arg> the equivalent call arguments
     */
    private function arrayToArgs(Array_ $array): array
    {
        $args = [];
        foreach ($array->items as $item) {
            if ($item !== null) {
                $args[] = new Arg($this->transform($item->value), $item->byRef, $item->unpack);
            }
        }

        return $args;
    }

    /**
     * Builds an `expect(...)->toMatcher(...)` expectation from a `should*` call.
     *
     * The receiver is the subject property when the call is on `$this`, otherwise the
     * (recursively transformed) receiver expression; the matcher name and negation are
     * resolved by {@see MatcherMap}.
     *
     * @param MethodCall $call        the `should*` method call
     * @param string     $matcherName the legacy matcher name (e.g. `shouldReturn`)
     *
     * @return Expr the `expect(...)->to...(...)` expression
     */
    private function buildExpectation(MethodCall $call, string $matcherName): Expr
    {
        $matcher = MatcherMap::translate($matcherName);

        $subjectExpr = $this->isThis($call->var)
            ? $this->subjectFetch()
            : $this->transform($call->var);

        $expect = new FuncCall(new Name('expect'), [new Arg($subjectExpr)]);
        $base = $matcher->isNegated() ? new MethodCall($expect, new Identifier('not')) : $expect;

        return new MethodCall($base, new Identifier($matcher->name()), $this->transformArgs($call->args));
    }

    /**
     * Builds an `allow(...)->toReturn/toThrow(...)` stub from a Prophecy will-call.
     *
     * `$collaborator->method(args)->willReturn(v)` becomes
     * `allow($collaborator->method(args))->toReturn(v)` (and likewise `willThrow` => `toThrow`).
     *
     * @param MethodCall $call the `willReturn`/`willThrow` method call
     * @param string     $name the will-call name (`willReturn` or `willThrow`)
     *
     * @return Expr the `allow(...)->to...(...)` expression
     */
    private function buildStub(MethodCall $call, string $name): Expr
    {
        $allow = new FuncCall(new Name('allow'), [new Arg($this->transform($call->var))]);
        $matcher = $name === 'willThrow' ? 'toThrow' : 'toReturn';

        return new MethodCall($allow, new Identifier($matcher), $this->transformArgs($call->args));
    }

    /**
     * Maps Prophecy's `Argument::*` matchers onto phpspec 9 argument matchers.
     *
     * Non-`Argument` static calls are returned unchanged. Unknown `Argument::*`
     * matchers are left in place and recorded as issues.
     *
     * @param StaticCall $call the static call to inspect
     *
     * @return Expr the mapped argument-matcher expression, or the original call
     */
    private function transformStaticCall(StaticCall $call): Expr
    {
        if (!$call->class instanceof Name || !$call->name instanceof Identifier) {
            return $call;
        }

        if ($call->class->getLast() !== 'Argument') {
            return $call;
        }

        $args = $this->transformArgs($call->args);

        return match ((string) $call->name) {
            'any' => new FuncCall(new Name('any'), []),
            'cetera' => new FuncCall(new Name('cetera'), []),
            'type' => new FuncCall(new Name('type'), $args),
            'that' => new FuncCall(new Name('callback'), $args),
            // exact()/is() simply assert on the literal value
            'exact', 'is' => $args[0] instanceof Arg ? $args[0]->value : $call,
            default => $this->unknownArgumentMatcher($call),
        };
    }

    /**
     * Falls back to `any()` for an unsupported `Argument::*` matcher and records a note.
     *
     * This is a deliberately lossy workaround: the original matcher constrained the
     * argument, whereas `any()` matches anything. It keeps the spec runnable; the note
     * flags where matching precision was lost.
     *
     * @param StaticCall $call the unrecognised `Argument::*` call
     *
     * @return FuncCall the `any()` argument matcher
     */
    private function unknownArgumentMatcher(StaticCall $call): FuncCall
    {
        $name = $call->name instanceof Identifier ? (string) $call->name : '?';
        $this->addNote("Replaced unsupported `Argument::{$name}()` with any() (less strict matching)", $call->getLine());

        return new FuncCall(new Name('any'), []);
    }

    /**
     * Records a blocking conversion issue, appending the source line when known.
     *
     * @param string $message the human-readable issue description
     * @param int    $line    the 1-based source line, or 0 when unknown
     */
    private function addIssue(string $message, int $line): void
    {
        $this->issues[] = $this->withLine($message, $line);
    }

    /**
     * Records a non-blocking note, appending the source line when known.
     *
     * @param string $message the human-readable note description
     * @param int    $line    the 1-based source line, or 0 when unknown
     */
    private function addNote(string $message, int $line): void
    {
        $this->notes[] = $this->withLine($message, $line);
    }

    /**
     * Appends a `(line N)` suffix to a message when the line is known.
     *
     * @param string $message the base message
     * @param int    $line    the 1-based source line, or 0 when unknown
     *
     * @return string the message with the optional line suffix
     */
    private function withLine(string $message, int $line): string
    {
        return $line > 0 ? "{$message} (line {$line})" : $message;
    }

    /**
     * Rewrites a method-call receiver, mapping `$this` to the subject property.
     *
     * @param Expr $var the original receiver expression
     *
     * @return Expr the rewritten receiver
     */
    private function transformReceiver(Expr $var): Expr
    {
        return $this->isThis($var) ? $this->subjectFetch() : $this->transform($var);
    }

    /**
     * Recursively transforms a list of call arguments.
     *
     * @param array<Arg|Node\VariadicPlaceholder> $args the original arguments
     *
     * @return array<Arg|Node\VariadicPlaceholder> the transformed arguments
     */
    private function transformArgs(array $args): array
    {
        return array_map(function ($arg) {
            if ($arg instanceof Arg) {
                return new Arg($this->transform($arg->value), $arg->byRef, $arg->unpack, [], $arg->name);
            }

            return $arg;
        }, $args);
    }

    /**
     * Tells whether an expression is the `$this` variable.
     *
     * @param Expr $expr the expression to inspect
     *
     * @return bool true when the expression is `$this`
     */
    private function isThis(Expr $expr): bool
    {
        return $expr instanceof Variable && $expr->name === 'this';
    }

    /**
     * Builds the `$this->subject` property-fetch node.
     *
     * @return PropertyFetch the `$this-><subject>` fetch
     */
    private function subjectFetch(): PropertyFetch
    {
        return new PropertyFetch(new Variable('this'), new Identifier($this->subject));
    }
}
