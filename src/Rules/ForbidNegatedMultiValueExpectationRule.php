<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Pest\Expectation;
use Pest\Expectations\OppositeExpectation;
use Pest\Mixins\Expectation as MixinExpectation;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;

use function array_any;
use function count;
use function in_array;
use function sprintf;

/**
 * Forbids a negated Pest expectation that checks several things at once.
 *
 * `toContain()` and `toContainEqual()` assert each of their values in turn, and
 * `toHaveProperties()` each name of its list. A negated expectation passes as soon
 * as the call it negates throws, so `->not->toContain(a, b)` fails only when `a`
 * and `b` are both there: a check that a secret or a name is absent passes while
 * one of them leaks. An explanation passed as the second value is a value too, so
 * such a line can never fail. `->each->not->…` runs the same negation per item.
 *
 * `toHaveKey()` and `toHaveProperty()` read their second argument as the value the
 * key or property holds, so `->not->toHaveKey($key, 'explanation')` passes while
 * the key is there. A second argument is reported whatever it is, one meant as a
 * value included, and so is a spread one, which can hold it; the message says how
 * to write either. A `message:` by name passes.
 *
 * The receiver is matched by type: Pest declares `$not` as `OppositeExpectation`
 * on `Pest\Expectation`, and `EachExpectation` mixes that declaration in, so
 * `->and($x)->not->…` and `->each->not->…` are both reached. An assertion such as
 * `toBeArray()` returns `Pest\Mixins\Expectation`, which declares no `$not`, so
 * after one PHPStan types `->not`, and every link after it, as an error; there a
 * `->not` is matched by its name in a chain whose last typed link is a Pest
 * expectation. `toHaveKeys()` is
 * left out on purpose: `OppositeExpectation` declares its own `toHaveKeys()`,
 * which checks one key at a time and fails on the first key that is there.
 *
 * Doctrine source: war-room §The Claim Gate — Choose the assertion that can fail.
 *
 * @implements Rule<MethodCall>
 */
final class ForbidNegatedMultiValueExpectationRule implements Rule
{
    private const array ALL_OF_METHODS = ['tocontain', 'tocontainequal'];

    private const string NAMES_METHOD = 'tohaveproperties';

    private const array VALUE_SECOND_METHODS = ['tohavekey', 'tohaveproperty'];

    private const string NEGATION_MEMBER = 'not';

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier) {
            return [];
        }

        $method = $node->name->toLowerString();
        $allOf = in_array($method, self::ALL_OF_METHODS, true);
        $valueSecond = in_array($method, self::VALUE_SECOND_METHODS, true);

        if (!$allOf && !$valueSecond && $method !== self::NAMES_METHOD) {
            return [];
        }

        if (!self::isNegated($node->var, $scope)) {
            return [];
        }

        $arguments = $node->getArgs();

        if ($valueSecond) {
            return self::givesAValue($arguments) ? [
                RuleErrorBuilder::message(sprintf(
                    'A negated %1$s() with a second or a spread argument can pass while the %2$s is there: Pest reads the second as the value it holds. Drop it, or give an explanation by name (message: \'<explanation>\'). To refuse one value only, read the value and negate that: expect($value)->not->toBe(<value>).',
                    $node->name->toString(),
                    $method === 'tohavekey' ? 'key' : 'property',
                ))
                    ->identifier('forbidNegatedMultiValueExpectation.valueInSecondPlace')
                    ->line($node->name->getStartLine())
                    ->build(),
            ] : [];
        }

        if (!($allOf ? self::severalValues($arguments) : self::severalNames($arguments))) {
            return [];
        }

        $written = $node->name->toString();
        $single = $allOf ? $written : 'toHaveProperty';

        return [
            RuleErrorBuilder::message(sprintf(
                'A negated %1$s() with several values fails only when all of them are there. Negate each value on its own (->not->%2$s(a)->not->%2$s(b)); to keep an explanation, assert str_contains() or in_array() with ->toBeFalse(\'<explanation>\').',
                $written,
                $single,
            ))
                ->identifier('forbidNegatedMultiValueExpectation.severalValues')
                ->line($node->name->getStartLine())
                ->build(),
        ];
    }

    private static function isNegated(Node\Expr $receiver, Scope $scope): bool
    {
        if (new ObjectType(OppositeExpectation::class)->isSuperTypeOf($scope->getType($receiver))->yes()) {
            return true;
        }

        return $receiver instanceof PropertyFetch
            && $receiver->name instanceof Identifier
            && $receiver->name->toString() === self::NEGATION_MEMBER
            && self::isPestChain($receiver->var, $scope);
    }

    /**
     * After a link typed as an error, every link is `mixed`, so the chain is followed
     * back to its last link known to be an object, or known not to be one; that
     * link is a Pest expectation, or the chain is not Pest.
     */
    private static function isPestChain(Node\Expr $link, Scope $scope): bool
    {
        while (true) {
            $type = $scope->getType($link);

            if (!$type->isObject()->maybe()) {
                return new ObjectType(Expectation::class)->isSuperTypeOf($type)->yes()
                    || new ObjectType(MixinExpectation::class)->isSuperTypeOf($type)->yes();
            }

            if (!$link instanceof MethodCall && !$link instanceof PropertyFetch) {
                return false;
            }

            $link = $link->var;
        }
    }

    /**
     * @param array<Arg> $arguments
     */
    private static function severalValues(array $arguments): bool
    {
        return count($arguments) > 1 || array_any($arguments, static fn(Arg $argument): bool => $argument->unpack);
    }

    /**
     * The value is the second argument by position, or `value:` by name; a spread argument can hold it.
     *
     * @param array<Arg> $arguments
     */
    private static function givesAValue(array $arguments): bool
    {
        return (isset($arguments[1]) && $arguments[1]->name === null)
            || array_any($arguments, static fn(Arg $argument): bool => $argument->unpack || $argument->name?->toString() === 'value');
    }

    /**
     * `toHaveProperties()` takes its names as one iterable; its second argument is a message.
     *
     * @param array<Arg> $arguments
     */
    private static function severalNames(array $arguments): bool
    {
        $names = $arguments[0] ?? null;

        if ($names === null) {
            return false;
        }

        if ($names->unpack || !$names->value instanceof Array_) {
            return true;
        }

        return count($names->value->items) > 1
            || array_any($names->value->items, static fn(Node\ArrayItem $item): bool => $item->unpack);
    }
}
