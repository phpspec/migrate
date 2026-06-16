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

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;

/**
 * Builds the phpspec 9 construction expression that replaces a legacy
 * `beConstructedWith()` / `beConstructedThrough()` call.
 *
 * Both the subject `let()` (in {@see SpecConverter}) and in-example construction
 * overrides (in {@see ExpressionTransformer}) share this logic.
 */
final class Construction
{
    /**
     * Builds a direct constructor call.
     *
     * `beConstructedWith($a, $b)` becomes `new Class($a, $b)`.
     *
     * @param Name                               $class the class-under-test name node
     * @param array<Arg|Node\VariadicPlaceholder> $args  the original beConstructedWith arguments
     *
     * @return New_ the `new Class(...)` expression
     */
    public static function with(Name $class, array $args): New_
    {
        return new New_($class, $args);
    }

    /**
     * Builds a static factory-method call.
     *
     * `beConstructedThrough('create', [$a])` becomes `Class::create($a)`. The first
     * argument is the factory method name; the optional second argument is an array
     * of the call arguments. The method name defaults to `create` when it cannot be
     * determined statically.
     *
     * @param Name                               $class the class-under-test name node
     * @param array<Arg|Node\VariadicPlaceholder> $args  the original beConstructedThrough arguments
     *
     * @return Expr the `Class::method(...)` static-call expression
     */
    public static function through(Name $class, array $args): Expr
    {
        $method = 'create';
        $callArgs = [];

        if (($args[0] ?? null) instanceof Arg && $args[0]->value instanceof String_) {
            $method = $args[0]->value->value;
        }

        if (($args[1] ?? null) instanceof Arg && $args[1]->value instanceof Array_) {
            foreach ($args[1]->value->items as $item) {
                if ($item !== null) {
                    $callArgs[] = new Arg($item->value, $item->byRef, $item->unpack);
                }
            }
        }

        return new StaticCall($class, new Identifier($method), $callArgs);
    }
}
