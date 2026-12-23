<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use ScriptDevelopment\PhpstanWarroomRules\Collectors\ResourceDataValidatorCollector;

use function array_flip;
use function array_intersect_key;
use function implode;
use function sprintf;

/**
 * Enforces ADR-0009 §EAGER_LOAD validator opt-in: a `ResourceData` subclass
 * declaring a non-empty `EAGER_LOAD`, `EAGER_LOAD_COUNT` or `EAGER_LOAD_SUM`
 * constant must call `validateRelationsLoaded()` somewhere in its method
 * bodies. Without the call, a relation the caller did not eager-load is
 * lazy-loaded once per row, and a missing aggregate fails open as `0` /
 * `null` rather than throwing — silently re-introducing the silent-zero bug
 * closed by kendo PR #1079 (KD-0494).
 *
 * Doctrine source: ADR-0009 §EAGER_LOAD validator opt-in. Codified after
 * kendo PR #1084 (Armorer, merged 2026-05-07 at db20ea9cf) added a Pest
 * arch test of this shape; war-room enforcement queue #55 promoted the
 * Level-1 territory-local arch test to a Level-2 cross-territory PHPStan
 * rule on 2026-05-07.
 *
 * Scope: classes whose ancestor chain includes the configured base FQCN
 * (default: `App\Http\Resources\ResourceData`). Inheritance is matched
 * via PHPStan reflection — short-name collisions in unrelated namespaces
 * do not fire.
 *
 * Detection (all four must hold):
 *   1. Class transitively extends the configured base class.
 *   2. Class declares at least one of `EAGER_LOAD` / `EAGER_LOAD_COUNT` /
 *      `EAGER_LOAD_SUM` as an own constant with a non-empty array value
 *      (empty array `[]` is a no-op and does not fire).
 *   3. Class body does NOT contain a method-call or static-call with name
 *      `validateRelationsLoaded` anywhere in any method (recursive walk).
 *   4. No ancestor, up to and including the configured base, declares a
 *      final `from()` whose body makes that call: a base whose final `from()`
 *      calls a private validator validates every subclass, which can
 *      neither override `from()` nor call the validator itself. Another final
 *      method that makes the call does not count, since `from()` need not
 *      call it. An ancestor outside the analysed paths is not read, so its
 *      subclasses are reported.
 *
 * Compliant call shapes (any one suffices):
 *   - `self::validateRelationsLoaded($model);`
 *   - `static::validateRelationsLoaded($model);`
 *   - `$this->validateRelationsLoaded($model);` (the base method is
 *      `protected static`; the instance form is also accepted for
 *      liberal compatibility with the source-of-truth Pest arch test).
 *
 * Implementation note: `ResourceDataValidatorCollector` reads each class's
 * own body, and this rule decides once every class is read, since a rule on
 * one class cannot see another class's method bodies.
 *
 * @phpstan-import-type Collected from ResourceDataValidatorCollector
 *
 * @implements Rule<CollectedDataNode>
 */
final class EnforceResourceDataValidatorOptInRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $collected = $node->get(ResourceDataValidatorCollector::class);
        $validating = [];

        foreach ($collected as $classes) {
            foreach ($classes as $class) {
                if ($class['validatesInFinalFrom']) {
                    $validating[$class['class']] = true;
                }
            }
        }

        $errors = [];

        foreach ($collected as $file => $classes) {
            foreach ($classes as $class) {
                $candidate = $class['candidate'];

                if ($candidate === null || array_intersect_key(array_flip($candidate['ancestors']), $validating) !== []) {
                    continue;
                }

                $errors[] = RuleErrorBuilder::message(sprintf(
                    '%s declares %s but does not call validateRelationsLoaded(), so a relation the caller did not eager-load is lazy-loaded once per row, and a missing aggregate reads as 0 or null, instead of failing (ADR-0009). '
                    . 'Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any relation or aggregate is read.',
                    $class['class'],
                    implode(', ', $candidate['constants']),
                ))
                    ->identifier('enforceResourceDataValidatorOptIn.missingValidatorCall')
                    ->file($file)
                    ->line($candidate['line'])
                    ->build();
            }
        }

        return $errors;
    }
}
