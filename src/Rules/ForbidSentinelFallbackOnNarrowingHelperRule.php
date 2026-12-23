<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use InvalidArgumentException;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\MixedType;
use PHPStan\Type\NeverType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;
use ScriptDevelopment\PhpstanWarroomRules\NodeVisitor\ReturnedExpressionVisitor;
use ScriptDevelopment\PhpstanWarroomRules\Support\NamespacePrefix;

use function mb_strtolower;
use function preg_match;
use function sprintf;
use function var_export;

/**
 * Forbids a SENTINEL fallback (`?? ''`, `?? 0`, `?: 'unknown'`) on the result of
 * a NARROWING HELPER — a boundary helper that takes `mixed` external data and
 * returns a nullable scalar, where `null` is the helper's way of saying "this
 * input was unreadable".
 *
 * A sentinel fallback converts that failure signal into a plausible-looking
 * value. The value then gets persisted, compared, or used to unlock a branch,
 * and the original unreadable input is unrecoverable. Confirmed damage from
 * tc-api PR #360:
 *
 *   - `?? ''` seeding `['']` — a one-element array holding an empty string reads
 *     as non-empty, which unlocked a `forceDelete()` wipe.
 *   - a gender written to the database as an empty `SET` string.
 *
 * A third bug in that PR — `Carbon::parse(text($leaf) ?? null)` writing `now()`
 * as a person's date of birth — is the MOTIVATION for this rule but explicitly
 * OUT OF ITS SCOPE. There is no literal sentinel there: `?? null` is the correct
 * half of the shape, and the damage happens one call later, when a sink
 * (`Carbon::parse()`) turns the preserved `null` into a plausible value. Catching
 * it needs sink-aware analysis (which callees are null-swallowing), not this
 * rule's fallback-shape matcher.
 *
 * The remediation is always one of: skip the write, fail closed (throw), or
 * handle `null` explicitly. `?? null` is deliberately NOT flagged — it preserves
 * the failure signal for the caller downstream.
 *
 * Doctrine source: war-room §Architectural Principles — Explicit over implicit
 * (a swallowed parse failure is the implicit path); fail-closed data-integrity
 * posture for the boundary/import surface.
 *
 * Detection is SHAPE-KEYED, never a helper-name list — a territory's helper
 * inventory changes, the shape does not. A left-hand call fires only when its
 * resolved reflection satisfies ALL of:
 *
 *   1. The declaring class (method / static call) or the function FQN (plain
 *      function) sits under a configured namespace prefix
 *      (`narrowingHelperNamespacePrefixes`, default `App\`). A union receiver
 *      (`Vendor\Reader|App\Support\LeafReader`) is resolved per class branch,
 *      and fires when ANY branch's method passes all three checks. This is the
 *      non-vendor gate: `filter_var(...) ?? ''` and any framework call are
 *      structurally out of scope, because a vendor helper's null contract is not
 *      ours to reason about.
 *   2. At least one REQUIRED parameter is typed `mixed` — explicitly or by being
 *      untyped (both resolve to `MixedType`). That is the boundary tell: the
 *      helper is handed unvalidated external data. An OPTIONAL mixed parameter
 *      does not count: `get(string $key, mixed $default = null): ?string` is a
 *      lookup helper whose `mixed` is the caller's own default, not untrusted
 *      input, and its `?? ''` is idiomatic.
 *   3. The return type is a nullable scalar or a nullable union of scalars
 *      (`?string`, `?int`, `?float`, `?bool`, `string|int|null`). Checked via the
 *      PHPStan Type API (`TypeCombinator::containsNull()` + a per-member scalar
 *      probe on the non-null remainder), never by string-comparing type names.
 *
 * The right-hand side must be a LITERAL sentinel — a scalar literal (`''`,
 * `0`, `0.0`, `'unknown'`), `true` / `false`, a class constant, a BARE GLOBAL
 * CONSTANT (`?? SOME_APP_DEFAULT`), or an empty array. A constant whose value
 * is `null` is not a sentinel — it is `?? null` by name. A non-literal right side
 * (a variable, a method call, a coalescing chain) is left alone on purpose: the
 * fallback may itself be a legitimate nullable, and flagging it is the
 * false-positive-rich half of the shape (ADR-0021 posture — false negatives
 * acceptable, false positives are not).
 *
 * `getNodeType()` is `Expr` rather than a narrower node because the two shapes
 * this rule must see — `Coalesce` (a `BinaryOp`) and the short `Ternary` — have
 * no common ancestor below `Expr`. Both are matched by an instanceof guard on
 * the first line, and the cheap sentinel check (AST-only bar a constant's
 * type) runs before any call reflection, so the per-node cost on non-matching
 * expressions is one instanceof.
 *
 * Deliberate misses:
 *
 *   - The long ternary (`$x = text($leaf) !== null ? text($leaf) : ''`) — an
 *     explicit null test IS the "handle null explicitly" remediation; only the
 *     eliding short form is the violation.
 *   - A helper result laundered through a variable
 *     (`$name = text($leaf); $name ?? ''`) — provenance is gone at the coalesce;
 *     closing it needs data-flow tracking, not a wider matcher.
 *   - An array-key reader (`intValue(array $source, string $key): ?int`): the
 *     same signature reads an external decode and the app's own row, and the
 *     rule cannot tell which, so counting an `array` parameter would report
 *     lookups.
 *
 * Known residual false positive: a first-party helper that takes a REQUIRED
 * `mixed` (or untyped) key AND returns a nullable scalar still matches even when
 * it is a lookup rather than a boundary reader — `get(mixed $key, string
 * $default = ''): ?string` is indistinguishable from a narrowing helper by
 * signature alone. The required/optional split above removes the common lookup
 * shape; for the rest the escape hatch is an inline PHPStan ignore comment
 * naming the `forbidSentinelFallbackOnNarrowingHelper.sentinelFallback`
 * identifier.
 *
 * A second residual false positive: a default for an input that validation
 * upstream already made absent-or-valid (`whole($validated['per_page'] ?? null)
 * ?? DEFAULT_PER_PAGE`). The validation is invisible here, and the same call on
 * unvalidated input hides a failure, so it takes the same inline ignore.
 *
 * A helper listed in `narrowingHelperNullMeansAbsent` (`FQCN::method`, by its
 * declaring class) returns null only for an absent value and throws on
 * unreadable input, so its fallbacks are not reported.
 *
 * @implements Rule<Expr>
 */
final class ForbidSentinelFallbackOnNarrowingHelperRule implements Rule
{
    private const string HELPER_SIGNATURE_PATTERN = '/\A\\\?(?<class>[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*(?:\\\[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)*)::(?<method>[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*)\z/';

    /** @var list<string> */
    private array $narrowingHelperNamespacePrefixes;

    /** @var array<string, true> lower-cased `FQCN::method` */
    private array $narrowingHelperNullMeansAbsent = [];

    /**
     * @param list<string> $narrowingHelperNamespacePrefixes namespace prefixes
     *                                                       whose classes /
     *                                                       functions are
     *                                                       first-party enough to
     *                                                       reason about
     * @param list<string> $narrowingHelperNullMeansAbsent   `FQCN::method`
     *                                                       helpers whose null
     *                                                       means absent; a
     *                                                       malformed entry
     *                                                       throws
     */
    public function __construct(
        private ReflectionProvider $reflectionProvider,
        array $narrowingHelperNamespacePrefixes = ['App\\'],
        array $narrowingHelperNullMeansAbsent = [],
    ) {
        $this->narrowingHelperNamespacePrefixes = NamespacePrefix::normalise($narrowingHelperNamespacePrefixes);

        foreach ($narrowingHelperNullMeansAbsent as $signature) {
            if (preg_match(self::HELPER_SIGNATURE_PATTERN, $signature, $matches) !== 1) {
                throw new InvalidArgumentException(sprintf("narrowingHelperNullMeansAbsent entry '%s' is not a `FQCN::method` signature (e.g. 'App\\Support\\RawColumn::optionalText'). A malformed entry exempts no helper, so it is refused rather than skipped.", $signature));
            }

            $this->narrowingHelperNullMeansAbsent[mb_strtolower($matches['class'] . '::' . $matches['method'])] = true;
        }
    }

    public function getNodeType(): string
    {
        return Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof Coalesce) {
            $call = $node->left;
            $fallback = $node->right;
            $operator = '??';
        } elseif ($node instanceof Ternary && $node->if === null) {
            $call = $node->cond;
            $fallback = $node->else;
            $operator = '?:';
        } else {
            return [];
        }

        // Cheapest of the two gates (AST-only except a constant's type) — run it
        // before any call reflection.
        $sentinel = $this->describeSentinel($fallback, $scope);

        if ($sentinel === null || $this->isDeclaredRefusal($node, $fallback, $scope)) {
            return [];
        }

        $helper = $this->resolveNarrowingHelper($call, $scope);

        if ($helper === null || isset($this->narrowingHelperNullMeansAbsent[mb_strtolower($helper)])) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                'Narrowing helper %s() returns null for unreadable input; the `%s %s` fallback hides that failure '
                . 'by turning it into a plausible value that gets persisted or unlocks a branch. '
                . 'Skip the write, fail closed, or handle null explicitly (`?? null` preserves the failure signal).',
                $helper,
                $operator,
                $sentinel,
            ))
                ->identifier('forbidSentinelFallbackOnNarrowingHelper.sentinelFallback')
                ->build(),
        ];
    }

    /**
     * Render the fallback expression when it is a literal sentinel, else null.
     * `null` itself is NOT a sentinel — it preserves the failure signal — and a
     * non-empty array literal is out of scope (its emptiness, not its content,
     * is what makes `[]` a plausible-looking value).
     *
     * A BARE GLOBAL CONSTANT (`?? SOME_APP_DEFAULT`) counts, for the same reason
     * a class constant does: it names one fixed, plausible value decided away
     * from the unreadable input, which is the failure this rule exists to see.
     * `true` / `false` reach this branch the same way. There is deliberately no
     * allowlist of constant names — a constant that is genuinely the caller's
     * own default is the non-literal half of the shape and should be written as
     * one (`?? $default`).
     *
     * A constant whose resolved value is `null` (`const MISSING = null`,
     * `Foo::NONE = null`) is NOT a sentinel: it is `?? null` under a name, and
     * preserves the failure signal the same way. The `null` literal itself is
     * a `ConstFetch` and is dropped by the same type check.
     */
    private function describeSentinel(Expr $expr, Scope $scope): ?string
    {
        if ($expr instanceof String_ || $expr instanceof Int_ || $expr instanceof Float_) {
            return var_export($expr->value, true);
        }

        if ($expr instanceof ConstFetch) {
            return $scope->getType($expr)->isNull()->yes() ? null : $expr->name->toString();
        }

        if ($expr instanceof ClassConstFetch && $expr->class instanceof Name && $expr->name instanceof Identifier) {
            return $scope->getType($expr)->isNull()->yes()
                ? null
                : $expr->class->toString() . '::' . $expr->name->toString();
        }

        if ($expr instanceof Array_) {
            return $expr->items === [] ? '[]' : null;
        }

        return null;
    }

    /**
     * `false` returned by a function declared to return `false` but never
     * `true` (`false|int|null`) is its typed refusal, not a plausible value. Only
     * a fallback that is the `return` statement's whole expression counts. A
     * closure returns to itself, so there the fallback is judged as anywhere
     * else.
     */
    private function isDeclaredRefusal(Expr $node, Expr $fallback, Scope $scope): bool
    {
        if (
            $node->getAttribute(ReturnedExpressionVisitor::ATTRIBUTE) !== true
            || !$scope->getType($fallback)->isFalse()->yes()
            || $scope->isInAnonymousFunction()
        ) {
            return false;
        }

        $function = $scope->getFunction();

        if ($function === null) {
            return false;
        }

        $returnType = $function->getVariants()[0]->getReturnType();

        return $returnType->isTrue()->no() && !$returnType->isFalse()->no();
    }

    /**
     * Resolve the left-hand call to its reflection and return a display name
     * (`App\Support\LeafReader::text`, `App\Support\text`) when it is a
     * narrowing helper; null otherwise.
     */
    private function resolveNarrowingHelper(Expr $expr, Scope $scope): ?string
    {
        if ($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) {
            if (!$expr->name instanceof Identifier) {
                return null;
            }

            $methodName = $expr->name->toString();

            // No `TypeCombinator::removeNull()` on the receiver, deliberately:
            // this rule only ever runs on the left operand of `??` / `?:`, and
            // PHPStan analyses that operand in isset-ish / truthy context, so a
            // nullable receiver is ALREADY narrowed to non-null in this scope
            // (verified on phpstan 2.2.7 for a nullable promoted property, a
            // nullable parameter, a nullable method-call receiver, a chained
            // `?->…?->`, and a nullable array offset — every one resolves to the
            // bare class). Stripping null again would be an unreachable branch.
            $calledOnType = $scope->getType($expr->var);

            // Per class branch, not `$calledOnType->getMethod()`: on a union
            // receiver that returns one merged reflection whose declaring
            // class is the FIRST branch's, so `Vendor\Reader|App\LeafReader`
            // would be judged by the vendor class alone. Any branch that is a
            // narrowing helper is enough — at runtime the object may be it.
            foreach ($calledOnType->getObjectClassReflections() as $classReflection) {
                if (!$classReflection->hasMethod($methodName)) {
                    continue;
                }

                $method = $classReflection->getMethod($methodName, $scope);
                $owner = $method->getDeclaringClass()->getName();

                if ($this->isNarrowingHelper($owner, $method->getVariants())) {
                    return $owner . '::' . $methodName;
                }
            }

            return null;
        }

        if ($expr instanceof StaticCall) {
            if (!$expr->name instanceof Identifier || !$expr->class instanceof Name) {
                return null;
            }

            $className = $scope->resolveName($expr->class);

            if (!$this->reflectionProvider->hasClass($className)) {
                return null;
            }

            $classReflection = $this->reflectionProvider->getClass($className);
            $methodName = $expr->name->toString();

            if (!$classReflection->hasMethod($methodName)) {
                return null;
            }

            $method = $classReflection->getMethod($methodName, $scope);
            $owner = $method->getDeclaringClass()->getName();

            return $this->isNarrowingHelper($owner, $method->getVariants())
                ? $owner . '::' . $methodName
                : null;
        }

        if ($expr instanceof FuncCall) {
            if (!$expr->name instanceof Name || !$this->reflectionProvider->hasFunction($expr->name, $scope)) {
                return null;
            }

            $function = $this->reflectionProvider->getFunction($expr->name, $scope);
            $owner = $function->getName();

            return $this->isNarrowingHelper($owner, $function->getVariants()) ? $owner : null;
        }

        return null;
    }

    /**
     * The three-part shape gate: first-party namespace, a `mixed` (or untyped)
     * parameter, and a nullable-scalar return.
     *
     * @param array<int, ParametersAcceptor> $variants
     */
    private function isNarrowingHelper(string $owner, array $variants): bool
    {
        if (!$this->isFirstParty($owner)) {
            return false;
        }

        $variant = $variants[0] ?? null;

        if ($variant === null) {
            return false;
        }

        return $this->hasMixedParameter($variant) && $this->returnsNullableScalar($variant->getReturnType());
    }

    /**
     * Matched on the owner's NAMESPACE, so a global function or class named
     * like a prefix (`app()`) is not inside it.
     */
    private function isFirstParty(string $owner): bool
    {
        $namespace = (new Name($owner))->slice(0, -1);

        return $namespace !== null && NamespacePrefix::containsAny($this->narrowingHelperNamespacePrefixes, $namespace->toString());
    }

    /**
     * A REQUIRED `mixed` parameter is the boundary tell. An UNTYPED parameter
     * also resolves to `MixedType` (implicit mixed), which is the same contract
     * from the caller's side, so both count.
     *
     * An OPTIONAL mixed parameter does not: `get(string $key, mixed $default =
     * null): ?string` is a lookup helper, and its `mixed` is the CALLER's own
     * default value flowing in, not unvalidated external data. Counting it made
     * every such lookup a narrowing helper and its idiomatic `?? ''` an error.
     */
    private function hasMixedParameter(ParametersAcceptor $variant): bool
    {
        foreach ($variant->getParameters() as $parameter) {
            if ($parameter->isOptional()) {
                continue;
            }

            if ($parameter->getType() instanceof MixedType) {
                return true;
            }
        }

        return false;
    }

    /**
     * True for `?string` / `?int` / `?float` / `?bool` and nullable unions of
     * those. Type-API only — never a string comparison on a type name.
     */
    private function returnsNullableScalar(Type $returnType): bool
    {
        if (!TypeCombinator::containsNull($returnType)) {
            return false;
        }

        $nonNull = TypeCombinator::removeNull($returnType);

        // A `null`-only return leaves NeverType behind. NeverType is the bottom
        // type, so every `is*()` probe answers yes — it must be rejected BEFORE
        // the scalar loop or a `: ?null` helper would match everything.
        if ($nonNull instanceof NeverType) {
            return false;
        }

        $members = $nonNull instanceof UnionType ? $nonNull->getTypes() : [$nonNull];

        foreach ($members as $member) {
            if (!$this->isScalar($member)) {
                return false;
            }
        }

        return true;
    }

    private function isScalar(Type $type): bool
    {
        return $type->isString()->yes()
            || $type->isInteger()->yes()
            || $type->isFloat()->yes()
            || $type->isBoolean()->yes();
    }
}
