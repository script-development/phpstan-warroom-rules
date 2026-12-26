<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use PHPStan\Type\Constant\ConstantIntegerType;
use PHPStan\Type\Type;

use function explode;

/**
 * The controller methods that a route's action argument names.
 */
final class RouteActions
{
    /** @var array<string, int> route method => position of its action argument */
    public const array ARGUMENT = [
        'get' => 1,
        'post' => 1,
        'put' => 1,
        'patch' => 1,
        'delete' => 1,
        'options' => 1,
        'any' => 1,
        'match' => 2,
    ];

    /**
     * @return list<array{string, string}>
     */
    public static function methods(Type $action, string $default = '__invoke'): array
    {
        $methods = [];

        foreach ($action->getConstantArrays() as $pair) {
            foreach ($pair->getOffsetValueType(new ConstantIntegerType(0))->getConstantStrings() as $controller) {
                foreach ($pair->getOffsetValueType(new ConstantIntegerType(1))->getConstantStrings() as $method) {
                    $methods[] = [$controller->getValue(), $method->getValue()];
                }
            }
        }

        foreach ($action->getConstantStrings() as $controller) {
            $parts = explode('@', $controller->getValue(), 2);
            $methods[] = [$parts[0], $parts[1] ?? $default];
        }

        return $methods;
    }
}
