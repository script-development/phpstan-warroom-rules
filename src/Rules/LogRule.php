<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use PhpParser\Node;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\FileTypeMapper;
use ScriptDevelopment\PhpstanWarroomRules\Support\AppendOnlyLogMessage;
use ScriptDevelopment\PhpstanWarroomRules\Support\AuditWriteMarker;

use function in_array;
use function mb_strtolower;

/**
 * Forbids update / delete / forceDelete / forceDeleteQuietly instance calls and
 * destroy / forceDestroy static calls on classes whose name contains "Log" or
 * "logs".
 *
 * Doctrine source: ADR-0001 §Append-only — audit records have no UPDATE, no DELETE.
 *
 * `forceDelete` / `forceDeleteQuietly` are covered alongside `delete` because on
 * a SoftDeletes-bearing model `->delete()` is a no-op against the underlying row
 * and `->forceDelete()` is the only call that actually purges. The rule's teeth
 * shouldn't depend on the migration-time convention that audit-log models never
 * adopt SoftDeletes.
 *
 * `Model::destroy()` / `Model::forceDestroy()` static-call shapes are covered
 * for the same reason: on a non-soft-delete log model `Model::destroy([1])`
 * does purge, and `Model::forceDestroy([1])` always purges. Both shapes share
 * the `logRule.logModification` identifier so consumer suppressions cover the
 * whole rule with one entry.
 *
 * A method marked `@audit-retention-prune <KEY>` may delete, and one marked
 * `@audit-anonymisation <KEY>` may update: `AuditWriteMarker` reads the marker,
 * and a marker without an ADR or ticket key exempts nothing.
 *
 * Substring matching is intentionally broad. False positives on classes like
 * "Catalog", "Blog", "Terminology", or domain models that include "log" in the
 * name should be suppressed per-territory via phpstan.neon ignoreErrors,
 * scoped to the offending path.
 *
 * `DB::table('logs')->truncate()`, `->delete()`, `->update()`, `->upsert()`
 * and `->forceDelete()` (and their `connection('...')->table('logs')` /
 * `$this->db->table('logs')` variants) are covered by the sibling
 * `LogBuilderTruncateRule`, which inspects the fluent chain for a `table()`
 * call with a Log-named string-literal argument. Both rules share the
 * `logRule.logModification` identifier so consumer `phpstan.neon`
 * `ignoreErrors` entries cover the whole append-only doctrine with one entry.
 *
 * @implements Rule<CallLike>
 */
final class LogRule implements Rule
{
    private const string IDENTIFIER = 'logRule.logModification';

    /** Lower-case: PHP dispatches method names case-insensitively, and the call's identifier is folded before the lookup (WR-1291). */
    private const array FORBIDDEN_INSTANCE_METHODS = ['delete', 'forcedelete', 'forcedeletequietly', 'update'];

    private const array FORBIDDEN_STATIC_METHODS = ['destroy', 'forcedestroy'];

    public function __construct(
        private readonly FileTypeMapper $fileTypeMapper,
    ) {}

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof MethodCall) {
            return $this->processMethodCall($node, $scope);
        }

        if ($node instanceof StaticCall) {
            return $this->processStaticCall($node, $scope);
        }

        return [];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function processMethodCall(MethodCall $node, Scope $scope): array
    {
        if (
            !$node->name instanceof Identifier
            || !in_array($node->name->toLowerString(), self::FORBIDDEN_INSTANCE_METHODS, true)
        ) {
            return [];
        }

        return $this->errorIfReceiverIsLog($node->name->toString(), $scope->getType($node->var)->getReferencedClasses(), $scope);
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function processStaticCall(StaticCall $node, Scope $scope): array
    {
        if (
            !$node->name instanceof Identifier
            || !in_array($node->name->toLowerString(), self::FORBIDDEN_STATIC_METHODS, true)
        ) {
            return [];
        }

        $referencedClasses = $node->class instanceof Name
            ? [$scope->resolveName($node->class)]
            : $scope->getType($node->class)->getReferencedClasses();

        return $this->errorIfReceiverIsLog($node->name->toString(), $referencedClasses, $scope);
    }

    /**
     * @param array<int, string> $referencedClasses
     *
     * @return list<IdentifierRuleError>
     */
    private function errorIfReceiverIsLog(string $method, array $referencedClasses, Scope $scope): array
    {
        foreach ($referencedClasses as $referencedClass) {
            if (
                mb_stripos($referencedClass, 'Log') !== false
                || mb_stripos($referencedClass, 'logs') !== false
            ) {
                $markerHint = AuditWriteMarker::hint(mb_strtolower($method), $scope, $this->fileTypeMapper);

                if ($markerHint === null) {
                    return [];
                }

                return [
                    RuleErrorBuilder::message(AppendOnlyLogMessage::for($method, $referencedClass, 'class', self::IDENTIFIER, $markerHint))
                        ->identifier(self::IDENTIFIER)
                        ->build(),
                ];
            }
        }

        return [];
    }
}
