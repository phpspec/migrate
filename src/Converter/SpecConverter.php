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

use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\UseItem;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter;
use PhpSpec\Migrate\Naming\ExampleName;
use PhpSpec\Migrate\Naming\SpecTarget;

/**
 * Converts a legacy phpspec (ObjectBehavior) spec into the phpspec 9 describe/it DSL.
 *
 * This class is responsible for the *file structure* (namespace removal, imports,
 * the describe() wrapper, the subject let() and the it() examples); the rewriting
 * of statements inside each example is delegated to {@see ExpressionTransformer}.
 */
final class SpecConverter
{
    /**
     * Lower-cased names of spec methods that are not examples.
     */
    private const NON_EXAMPLE_METHODS = ['let', 'letgo', 'getmatchers'];

    /**
     * Parser configured for the PHP version running this tool.
     */
    private readonly Parser $parser;

    /**
     * Pretty-printer used to render the generated AST back to source.
     */
    private readonly PrettyPrinter\Standard $printer;

    public function __construct()
    {
        // Parse using the PHP version that is actually running this tool.
        $this->parser = (new ParserFactory())->createForHostVersion();
        $this->printer = new PrettyPrinter\Standard();
    }

    /**
     * Converts legacy spec source into phpspec 9 source.
     *
     * Returns a result whose code is empty when the input is not a phpspec
     * ObjectBehavior spec. Constructs that cannot be confidently converted are
     * reported as issues and, when $tryHard is enabled, annotated in-place with
     * `// TODO` comments rather than causing the file to be skipped by callers.
     *
     * @param string $php     the legacy spec source code
     * @param bool   $tryHard when true, annotate unconvertible constructs instead of
     *                       leaving them silently unchanged
     *
     * @return ConversionResult the generated code together with any conversion issues
     */
    public function convert(string $php, bool $tryHard = false): ConversionResult
    {
        $ast = $this->parser->parse($php) ?? [];

        [$namespaceName, $statements] = $this->unwrapNamespace($ast);

        $specClass = $this->findSpecClass($statements);
        if (!$specClass instanceof Class_) {
            return new ConversionResult('', ['No phpspec ObjectBehavior class found.']);
        }

        $target = SpecTarget::fromSpec($namespaceName, (string) $specClass->name);
        $expressions = new ExpressionTransformer($target->subjectProperty(), $target->shortName(), $tryHard);

        $body = array_merge(
            [$this->buildSubjectLet($this->findLet($specClass), $target)],
            $this->buildCustomMatchers($specClass),
        );
        foreach ($specClass->getMethods() as $method) {
            if ($this->isExample($method)) {
                $body[] = $this->buildExample($method, $expressions);
            }
        }

        $describe = new Expression(new FuncCall(new Name('describe'), [
            new Arg(new ClassConstFetch(new Name($target->shortName()), new Identifier('class'))),
            new Arg(new Closure(['params' => [], 'stmts' => $body])),
        ]));

        [$functions, $helperNotes] = $this->buildHelperFunctions($specClass);

        $issues = $expressions->issues();
        $notes = array_merge($helperNotes, $expressions->notes());

        return new ConversionResult(
            $this->render($this->buildUseStatements($statements, $target), $describe, $functions),
            $issues,
            $notes,
        );
    }

    /**
     * Assembles the final file: `<?php`, the imports, the describe() block, then any
     * helper functions, each separated by a blank line.
     *
     * @param Use_[]      $uses      the import statements to render
     * @param Expression  $describe  the top-level `describe(...)` statement
     * @param Function_[] $functions the helper functions extracted from the spec class
     *
     * @return string the complete phpspec 9 file contents
     */
    private function render(array $uses, Expression $describe, array $functions): string
    {
        $sections = ['<?php'];

        if ($uses !== []) {
            $sections[] = $this->printer->prettyPrint($uses);
        }

        $sections[] = $this->printer->prettyPrint([$describe]);

        foreach ($functions as $function) {
            $sections[] = $this->printer->prettyPrint([$function]);
        }

        return implode("\n\n", $sections) . "\n";
    }

    /**
     * Extracts private/protected helper methods into top-level functions.
     *
     * Helper methods have no place inside the closure-based DSL, so each becomes a
     * free function (same name, parameters, return type and body) emitted after the
     * describe() block. A note is recorded for each, since a helper that referenced
     * `$this` (the subject/collaborators) will need manual adjustment.
     *
     * @param Class_ $specClass the legacy spec class
     *
     * @return array{Function_[], list<string>} the extracted functions and their notes
     */
    private function buildHelperFunctions(Class_ $specClass): array
    {
        $functions = [];
        $notes = [];

        foreach ($specClass->getMethods() as $method) {
            if ($method->isPublic()) {
                continue;
            }

            if (in_array(strtolower((string) $method->name), self::NON_EXAMPLE_METHODS, true)) {
                continue;
            }

            $functions[] = new Function_((string) $method->name, [
                'byRef' => $method->byRef,
                'params' => $method->params,
                'returnType' => $method->returnType,
                'stmts' => $method->stmts ?? [],
            ]);

            $notes[] = sprintf(
                'Extracted helper method `%s()` to a top-level function (line %d) — '
                . 'review it if it referenced $this.',
                (string) $method->name,
                $method->getLine(),
            );
        }

        return [$functions, $notes];
    }

    /**
     * Unwraps the (optional) namespace, returning its name and contained statements.
     *
     * @param Stmt[] $ast the top-level statements parsed from the spec
     *
     * @return array{string, Stmt[]} the namespace name (empty when none) and its statements
     */
    private function unwrapNamespace(array $ast): array
    {
        foreach ($ast as $node) {
            if ($node instanceof Namespace_) {
                return [$node->name !== null ? $node->name->toString() : '', $node->stmts];
            }
        }

        return ['', $ast];
    }

    /**
     * Finds the spec class, i.e. the first class that extends a base class (ObjectBehavior).
     *
     * @param Stmt[] $statements the statements to search
     *
     * @return Class_|null the spec class, or null when none is found
     */
    private function findSpecClass(array $statements): ?Class_
    {
        foreach ($statements as $node) {
            if ($node instanceof Class_ && $node->extends instanceof Name) {
                return $node;
            }
        }

        return null;
    }

    /**
     * Finds the spec's `let()` method, if any.
     *
     * @param Class_ $specClass the spec class
     *
     * @return ClassMethod|null the `let()` method, or null when absent
     */
    private function findLet(Class_ $specClass): ?ClassMethod
    {
        foreach ($specClass->getMethods() as $method) {
            if (strtolower((string) $method->name) === 'let') {
                return $method;
            }
        }

        return null;
    }

    /**
     * Builds the subject `let()` for the describe block.
     *
     * Produces `let('subject', fn(<collaborators>) => new Class(...))` from the legacy
     * `let()` body (beConstructedWith / beConstructedThrough), defaulting to a
     * no-argument construction when the spec never constructs explicitly.
     *
     * @param ClassMethod|null $let    the legacy `let()` method, or null when absent
     * @param SpecTarget       $target the resolved class-under-test descriptor
     *
     * @return Expression the `let('subject', ...)` statement
     */
    private function buildSubjectLet(?ClassMethod $let, SpecTarget $target): Expression
    {
        $arrow = new ArrowFunction([
            'params' => $let?->params ?? [],
            'expr' => $this->buildConstruction($let, $target),
        ]);

        return new Expression(new FuncCall(new Name('let'), [
            new Arg(new String_($target->subjectProperty())),
            new Arg($arrow),
        ]));
    }

    /**
     * Builds the construction expression for the subject `let()`.
     *
     * Scans the legacy `let()` body for a beConstructedWith / beConstructedThrough
     * call; when none is present, defaults to a no-argument `new Class()`.
     *
     * @param ClassMethod|null $let    the legacy `let()` method, or null when absent
     * @param SpecTarget       $target the resolved class-under-test descriptor
     *
     * @return Expr the `new Class(...)` or `Class::factory(...)` expression
     */
    private function buildConstruction(?ClassMethod $let, SpecTarget $target): Expr
    {
        $className = new Name($target->shortName());

        foreach ($let?->stmts ?? [] as $stmt) {
            if (!$stmt instanceof Expression || !$stmt->expr instanceof MethodCall) {
                continue;
            }

            $call = $stmt->expr;
            if (!$this->isThis($call->var) || !$call->name instanceof Identifier) {
                continue;
            }

            if ((string) $call->name === 'beConstructedWith') {
                return Construction::with($className, $call->args);
            }

            if ((string) $call->name === 'beConstructedThrough') {
                return Construction::through($className, $call->args);
            }
        }

        return new New_($className);
    }

    /**
     * Turns a legacy `getMatchers()` array into `addMatcher('toName', $callback)` statements.
     *
     * Each inline matcher `name` becomes the matcher `toName`. Returns an empty list
     * when the spec defines no custom matchers.
     *
     * @param Class_ $specClass the spec class
     *
     * @return Expression[] the `addMatcher(...)` statements
     */
    private function buildCustomMatchers(Class_ $specClass): array
    {
        $getMatchers = null;
        foreach ($specClass->getMethods() as $method) {
            if (strtolower((string) $method->name) === 'getmatchers') {
                $getMatchers = $method;
                break;
            }
        }

        if ($getMatchers === null) {
            return [];
        }

        $array = null;
        foreach ($getMatchers->stmts ?? [] as $stmt) {
            if ($stmt instanceof Return_ && $stmt->expr instanceof Array_) {
                $array = $stmt->expr;
                break;
            }
        }

        if ($array === null) {
            return [];
        }

        $calls = [];
        foreach ($array->items as $item) {
            if ($item === null || !$item->key instanceof String_) {
                continue;
            }

            $name = 'to' . ucfirst($item->key->value);
            $calls[] = new Expression(new FuncCall(new Name('addMatcher'), [
                new Arg(new String_($name)),
                new Arg($item->value),
            ]));
        }

        return $calls;
    }

    /**
     * Tells whether a spec method is an example (as opposed to let/letGo/getMatchers or a helper).
     *
     * @param ClassMethod $method the spec method to classify
     *
     * @return bool true when the method should become an `it(...)` example
     */
    private function isExample(ClassMethod $method): bool
    {
        if (!$method->isPublic()) {
            return false;
        }

        return !in_array(strtolower((string) $method->name), self::NON_EXAMPLE_METHODS, true);
    }

    /**
     * Builds an `it("title", function (...) { ... })` example from a legacy example method.
     *
     * The method name is humanised into the title, its parameters (collaborators) are
     * preserved as the closure parameters, and its body is rewritten by the transformer.
     *
     * @param ClassMethod           $method      the legacy example method
     * @param ExpressionTransformer $expressions the transformer used to rewrite the body
     *
     * @return Expression the `it(...)` statement
     */
    private function buildExample(ClassMethod $method, ExpressionTransformer $expressions): Expression
    {
        $title = ExampleName::fromMethod((string) $method->name);

        $closure = new Closure([
            'params' => $method->params,
            'stmts' => $expressions->transformStatements($method->stmts ?? []),
        ]);

        return new Expression(new FuncCall(new Name('it'), [
            new Arg(new String_($title, ['kind' => String_::KIND_DOUBLE_QUOTED])),
            new Arg($closure),
        ]));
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
     * Rebuilds the import list for the generated file.
     *
     * Keeps the original imports (minus phpspec/Prophecy internals) and makes sure
     * the class-under-test is imported.
     *
     * @param Stmt[]     $statements the statements of the original (namespaced) spec
     * @param SpecTarget $target     the resolved class-under-test descriptor
     *
     * @return Use_[] the import statements for the generated file
     */
    private function buildUseStatements(array $statements, SpecTarget $target): array
    {
        $uses = [];
        $hasTarget = false;

        foreach ($statements as $node) {
            if (!$node instanceof Use_) {
                continue;
            }

            $kept = [];
            foreach ($node->uses as $use) {
                $name = $use->name->toString();
                if ($name === 'PhpSpec\\ObjectBehavior' || str_starts_with($name, 'Prophecy\\')) {
                    continue;
                }
                if ($name === $target->classFqcn()) {
                    $hasTarget = true;
                }
                $kept[] = $use;
            }

            if ($kept !== []) {
                $uses[] = new Use_($kept, $node->type);
            }
        }

        if (!$hasTarget) {
            array_unshift($uses, new Use_([new UseItem(new Name($target->classFqcn()))]));
        }

        return $uses;
    }
}
