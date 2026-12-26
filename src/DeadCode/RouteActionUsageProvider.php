<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\DeadCode;

use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Routing\RouteRegistrar;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\Scope;
use PHPStan\Type\ObjectType;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodRef;
use ShipMonk\PHPStan\DeadCode\Graph\ClassMethodUsage;
use ShipMonk\PHPStan\DeadCode\Graph\UsageOrigin;
use ShipMonk\PHPStan\DeadCode\Provider\MemberUsageProvider;

/**
 * Marks what the detector's own route support misses: the action of a route
 * behind an attribute, `Route::middleware(...)->get($uri, $action)`, and the
 * `join()` of a channel class given to a broadcaster.
 */
final class RouteActionUsageProvider implements MemberUsageProvider
{
    public function getUsages(Node $node, Scope $scope): array
    {
        if (!$node instanceof MethodCall || !$node->name instanceof Identifier || $node->isFirstClassCallable()) {
            return [];
        }

        $method = $node->name->toLowerString();
        $position = $method === 'channel' ? 1 : RouteActions::ARGUMENT[$method] ?? null;
        $action = $position === null ? null : $node->getArgs()[$position] ?? null;

        if ($action === null) {
            return [];
        }

        $owner = $method === 'channel' ? Broadcaster::class : RouteRegistrar::class;

        if (!(new ObjectType($owner))->isSuperTypeOf($scope->getType($node->var))->yes()) {
            return [];
        }

        $usages = [];

        foreach (RouteActions::methods($scope->getType($action->value), $method === 'channel' ? 'join' : '__invoke') as [$class, $called]) {
            foreach ([$called, '__construct'] as $used) {
                $usages[] = new ClassMethodUsage(
                    UsageOrigin::createRegular($node, $scope),
                    new ClassMethodRef($class, $used, possibleDescendant: false),
                );
            }
        }

        return $usages;
    }
}
