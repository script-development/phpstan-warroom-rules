<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

use function array_map;
use function implode;
use function in_array;
use function preg_match;
use function sprintf;

/**
 * Enforces ADR-0012 §FormRequest → DTO Flow: every concrete `FormRequest`
 * subclass must define (or inherit) a `toDto()` method — or its ADR-0020
 * bulk-list sibling `toDtos()` (one request → `list<…Data>`), or a name the
 * consumer adds to these two in `formRequestToDtoMethodNames` — so validated
 * input crosses the HTTP boundary as a typed DTO, never as a raw validated
 * array. Without one, controllers hand `$request->validated()`
 * arrays to Actions — untyped, key-renameable, and invisible to static
 * analysis.
 *
 * Doctrine source: ADR-0012 (FormRequest → DTO Flow). Promoted from
 * entreezuil's reflection-based Pest arch test
 * (`tests/Arch/FormRequestsTest.php`, "form requests with mutation actions
 * define toDto method") — the second instance of the "arch test detects
 * misuse but not omission" enforcement shape under war-room enforcement
 * queue #55, dispositioned for Phase-2 promotion by the Commander on
 * 2026-05-07. Sister of `EnforceResourceDataValidatorOptInRule` (instance 3,
 * PR #20).
 *
 * Scope: classes whose ancestor chain includes the configured base FQCN
 * (default: `Illuminate\Foundation\Http\FormRequest`). Inheritance is
 * matched via PHPStan reflection — short-name collisions in unrelated
 * namespaces do not fire. Abstract classes are skipped (the per-territory
 * `BaseFormRequest` shape is an intermediate layer, not a mutation request).
 *
 * Detection (all three must hold):
 *   1. Class transitively extends the configured base class.
 *   2. Class is concrete (abstract intermediates are exempt).
 *   3. Class neither declares nor inherits a method the contract above
 *      accepts — own declarations, parent-class declarations, and
 *      trait-provided methods all satisfy it (mirroring the source-of-truth
 *      Pest test's `method_exists()` matcher, which accepts `toDto()` and
 *      `toDtos()`). `toDtos()` is the ADR-0020 bulk-list
 *      convention (bulk-reorder requests convert to `list<…Data>`); the
 *      singular check alone false-positived on every such request.
 *
 * Legitimately DTO-less requests (entreezuil precedent: `LoginRequest`,
 * whose auth flow calls `AuthManager::attempt()` directly) are suppressed
 * one of two ways, both consumer-config-driven — never by name inside the
 * rule, per the package convention:
 *   1. Per-file `phpstan.neon` `ignoreErrors` keyed on the identifier +
 *      path (brittle to file moves).
 *   2. The `formRequestToDtoExemptClasses` PHPStan parameter — a list of
 *      fully-qualified class names to skip (matched by exact FQCN). This is
 *      the class-keyed alternative to `ignoreErrors`, intended for porting a
 *      retiring local arch test's FQCN exemption list into package config
 *      1:1. A consumer-supplied FQCN list is *config*, not a rule-body
 *      literal — no class name is ever hardcoded in this rule, so the
 *      "never by name inside the rule" convention is preserved.
 *
 * Implementation note: the constructor default uses `FormRequest::class`
 * (compile-time constant, never autoloads) instead of an FQCN string
 * literal. Pint's class_keyword fixer calls class_exists() on string
 * literals that look like class names, and the Pint phar bundles a real
 * `Illuminate\Foundation\Http\FormRequest` whose ValidatesWhenResolvedTrait
 * dependency is NOT bundled — a bare FQCN string literal for this class
 * anywhere in the package's PHP source makes `composer format` fatal with
 * "Trait not found". An FQCN the phar CAN load is worse than fatal: the fixer
 * silently rewrites it back to `::class`, so the literal never survives a
 * format run at all. The `use` import is alias-only; consumers analysing
 * non-Laravel trees are unaffected because `::class` resolution requires no
 * autoload.
 *
 * @implements Rule<InClassNode>
 */
final class EnforceFormRequestToDtoRule implements Rule
{
    /**
     * The DTO-handoff contract is satisfied by either the singular `toDto()`
     * (one request → one typed DTO) or the plural `toDtos()` (ADR-0020
     * bulk-list pattern — one request → `list<…Data>`, e.g. a bulk-reorder
     * request). A class declaring or inheriting EITHER satisfies the
     * contract; only a class with NEITHER is flagged. Mirrors the
     * source-of-truth Pest test (`FormRequestsTest`) which already accepts
     * both method names.
     *
     * @var list<string>
     */
    private const array DTO_METHOD_NAMES = ['toDto', 'toDtos'];

    private const string METHOD_NAME_PATTERN = '/\A[A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*\z/';

    private string $formRequestBaseClass;

    /** @var list<string> */
    private array $dtoMethodNames;

    /**
     * @param list<string> $exemptClasses  fully-qualified class names to skip
     *                                     (exact-FQCN match); the class-keyed
     *                                     alternative to `ignoreErrors`,
     *                                     supplied only from consumer config
     * @param list<string> $dtoMethodNames method names accepted besides
     *                                     `toDto` and `toDtos`
     *
     * @throws InvalidArgumentException
     */
    public function __construct(
        private ReflectionProvider $reflectionProvider,
        ?string $formRequestBaseClass = null,
        private array $exemptClasses = [],
        array $dtoMethodNames = [],
    ) {
        if ($formRequestBaseClass !== null && !$reflectionProvider->hasClass($formRequestBaseClass)) {
            throw new InvalidArgumentException(sprintf("formRequestBaseClass '%s' names no class. A base that does not exist switches the rule off, so it is refused rather than skipped.", $formRequestBaseClass));
        }

        foreach ($dtoMethodNames as $name) {
            if (preg_match(self::METHOD_NAME_PATTERN, $name) !== 1) {
                throw new InvalidArgumentException(sprintf("formRequestToDtoMethodNames entry '%s' is not a method name (e.g. 'toFilterDto'). A malformed entry would accept no method, so it is refused rather than skipped.", $name));
            }
        }

        $this->formRequestBaseClass = $formRequestBaseClass ?? FormRequest::class;
        $this->dtoMethodNames = [...self::DTO_METHOD_NAMES, ...$dtoMethodNames];
    }

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $classNode = $node->getOriginalNode();

        if (!$classNode instanceof Class_) {
            return [];
        }

        if ($classNode->isAbstract()) {
            return [];
        }

        $classReflection = $node->getClassReflection();

        if (!$this->extendsFormRequestBase($classReflection)) {
            return [];
        }

        foreach ($this->dtoMethodNames as $method) {
            if ($classReflection->hasNativeMethod($method)) {
                return [];
            }
        }

        // Class-keyed consumer exemption: exact-FQCN match against the
        // configured list. Predictable (no short-name collisions), and it
        // ports a retiring local arch test's exempt-class list 1:1. Names
        // live in consumer config, never in this rule body.
        if (in_array($classReflection->getName(), $this->exemptClasses, true)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                '%s extends FormRequest but does not define a %s method, so its validated data can only reach an Action as a raw array (ADR-0012). '
                . 'Define toDto() returning the DTO the Action takes (toDtos() for a list), or list the class in the formRequestToDtoExemptClasses parameter.',
                $classReflection->getName(),
                implode('/', array_map(static fn(string $name): string => $name . '()', $this->dtoMethodNames)),
            ))
                ->identifier('enforceFormRequestToDto.missingToDtoMethod')
                ->line($classNode->getStartLine())
                ->build(),
        ];
    }

    /**
     * Inheritance gate: the class must be a (transitive) subclass of the
     * configured base FQCN. Uses PHPStan reflection — handles intermediate
     * abstract layers and namespace-relative `extends` clauses. Short-name
     * collisions in unrelated namespaces do not match, and the base class
     * itself is not a subclass of itself.
     *
     * Resolves the configured base FQCN to a `ClassReflection` and calls
     * `isSubclassOfClass()` (the non-deprecated form; `isSubclassOf(string)`
     * is `@deprecated` in PHPStan 2.2+ and removed in 3.x). When the base
     * class is absent from the analysed tree (`hasClass()` false) the method
     * returns `false` — reproducing the deprecated string form's own no-op
     * exactly (its body is `if (!hasClass($fqcn)) return false;`). This is the
     * load-bearing "consumers analysing non-Laravel trees are unaffected"
     * guarantee: a tree with no `Illuminate\Foundation\Http\FormRequest`
     * (the default base is stub-only, not a standalone Composer package)
     * never fires the rule.
     */
    private function extendsFormRequestBase(ClassReflection $classReflection): bool
    {
        if (!$this->reflectionProvider->hasClass($this->formRequestBaseClass)) {
            return false;
        }

        return $classReflection->isSubclassOfClass(
            $this->reflectionProvider->getClass($this->formRequestBaseClass),
        );
    }
}
