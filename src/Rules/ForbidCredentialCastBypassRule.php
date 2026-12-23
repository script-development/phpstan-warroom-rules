<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Casts\AsEncryptedArrayObject;
use Illuminate\Database\Eloquent\Casts\AsEncryptedCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PHPStan\Analyser\Scope;
use PHPStan\Parser\Parser;
use PHPStan\Parser\ParserErrorsException;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use PHPStan\Type\UnionType;

use function array_filter;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_reverse;
use function array_unique;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function is_string;
use function mb_ltrim;
use function min;
use function sprintf;
use function strcasecmp;

/**
 * Forbids naming a `hashed`- or `encrypted`-cast Eloquent attribute as a key in
 * a QUERY-BUILDER write payload — `Model::query()->…->update([...])`,
 * `->insert(...)`, `->upsert(...)`, a relation-derived builder write, or a
 * `DB::table('…')` write on a table mapped to a model.
 *
 * Doctrine source: war-room §Architectural Principles #1 (Explicit over
 * implicit) + #10 (credential handling / rotation-invariance); ISO 27001 A.5.33
 * and AVG on the compliance territories.
 *
 * **Why this is a security rule, not a style rule.** Attribute casts fire on
 * the MODEL path only — `setAttribute()` runs the `hashed` / `encrypted` cast
 * when you assign `$model->password = $plain` and `save()`. A query-builder
 * write skips the model entirely: `Builder::update()` delegates to
 * `toBase()->update()`, which ships the array straight to SQL. The value lands
 * in the column verbatim — no hash, no encryption, no exception, and a green
 * test suite, because a test that reads the column back gets exactly what it
 * wrote. The failure is silent at every layer and is only ever discovered by
 * reading the database, and nothing but author preference separates the
 * model idiom from the builder one, often a file apart.
 *
 * Detection has three independent halves, and the rule stays SILENT unless all
 * three resolve — a credential-flavoured false positive spends the gate's
 * authority faster than almost any other kind (ADR-0021 posture). Read that as
 * the DISPOSITION it is, not as a guarantee: it says what the rule does when it
 * cannot resolve something, not that everything it does resolve is right. The
 * false positives this rule has actually shipped were all cases where it
 * resolved something confidently and wrongly, and each is now a fixture:
 *
 *   1. **Write verb + payload.** The call is one of the verbs in
 *      `WRITE_METHODS` — `update`, `insert`, `insertOrIgnore`, `insertGetId`,
 *      `upsert`, `updateOrInsert`, the Postgres-only `updateFrom` and
 *      `insertOrIgnoreReturning`, `incrementOrCreate`, and the increment family
 *      loud and quiet, whose extra payload reaches SQL through
 *      `update(array_merge($columns, $extra))` — and the payload argument
 *      resolves to a CONSTANT array type, so its keys are statically known.
 *      Each payload slot carries a parameter NAME as well as a position,
 *      because a named argument does not sit at its parameter's index once an
 *      earlier optional one is skipped (`increment('votes', extra: […])`); the
 *      names are checked against Laravel's own signatures by a test, since a
 *      rename upstream would otherwise disable the named lookup in silence. A payload built dynamically (`$data` of unknown
 *      shape, computed keys) is not a constant array type and is silent.
 *      Because the check is TYPE-based rather than AST-literal, a payload
 *      hoisted into a variable (`$p = ['password' => …]; $q->update($p);`) is
 *      still caught. A list-of-rows payload (`insert([[…], […]])`, `upsert`)
 *      is recognised by shape — all-integer keys over constant-array values —
 *      and each row's keys are collected.
 *
 *      Deliberately ABSENT from the verb list: `create`, `updateOrCreate`,
 *      `firstOrCreate`, `createOrFirst`. Those are Eloquent-builder methods
 *      that instantiate a model and `save()` it, so casts DO fire — flagging
 *      them would criminalize the remediation.
 *
 *   2. **Receiver is a builder — and, for eight verbs, a model too.** The
 *      receiver type must be a subtype of
 *      `Illuminate\Database\Eloquent\Builder`,
 *      `Illuminate\Database\Query\Builder`, or
 *      `Illuminate\Database\Eloquent\Relations\Relation`. A `Model` receiver is
 *      excluded for every OTHER verb, which is what keeps the model path
 *      silent: `$model->update([...])` routes through `fill()` →
 *      `setAttribute()` and casts fire, so it is correct and must not fire.
 *
 *      **The exception is the increment family** (`MODEL_BYPASSING_METHODS`),
 *      and it is not a carve-out for convenience — `Model::increment()` is
 *      `protected`, but `Model::__call()` names all eight and forwards to them,
 *      and `Model::incrementOrDecrement()` casts the in-memory attribute
 *      through `forceFill($extra)` while handing the SAME `$extra` uncast to
 *      the query builder. The object ends up right and the row ends up
 *      plaintext. So "the model path is safe" is true per VERB, never
 *      structurally, and this list is the whole of the exception.
 *
 *   3. **Model resolution.** From an Eloquent `Builder<TModel>` or a
 *      `Relation<TRelatedModel, …>` the model comes out of the GENERIC
 *      argument — the first type argument that is a `Model` subtype, per UNION
 *      BRANCH: `Builder<User>|Builder<AuditLog>` is two cast maps, and letting
 *      one branch speak for both is wrong in both directions. For a
 *      relation the first template parameter is `TRelatedModel`, which is the
 *      model whose table the write targets, so the same "first Model-subtype
 *      argument" reading is correct for both. A bare
 *      `Illuminate\Database\Query\Builder` (what `DB::table('x')` yields)
 *      carries NO model in its type, so it is resolved by walking the fluent
 *      chain back to the nearest `table('…')` or `from('…')` call with a
 *      string-literal argument and looking that table name up in the
 *      configured `credentialCastTableModels` map. That map is EMPTY by default, so
 *      `DB::table()` writes are silent until a consumer opts in — guessing a
 *      model from a table name by inflection would be exactly the
 *      false-positive source this rule cannot afford.
 *
 * **Reading the casts.** The model's cast map is read from SOURCE, because
 * neither shape is reachable through reflection alone: the modern
 * `protected function casts(): array` form needs a method body, and invoking it
 * would mean instantiating an Eloquent model inside the analyser. The rule
 * injects a PHPStan parser, parses the file `ClassReflection::getFileName()`
 * names, locates the class by resolved `namespacedName`, and collects
 * `'column' => 'cast'` pairs — a `Cast::class` value read as its class name.
 *
 * **The injected parser must not strip method bodies, and that is a wiring
 * constraint, not a preference (WR-1462).** `@defaultAnalysisParser` is
 * `CachedParser(PathRoutingParser)`, and `PathRoutingParser` routes any file
 * OUTSIDE the current invocation's analysed set through `CleaningParser`, whose
 * `CleaningVisitor` sets `ClassMethod::$stmts = []`. A model that is not itself
 * being analysed — the ordinary case, since the file under analysis is the one
 * doing the writing, and a warm result cache narrows the analysed set to the
 * CHANGED files even in a full project run — then arrives with an empty
 * `casts()` body. `extension.neon` therefore wires
 * `@currentPhpVersionRichParser`, which keeps bodies whatever the analysed set
 * is, and a container-resolution test asserts the wired parser's class rather
 * than trusting the NEON. The cost of the uncached parser is one parse per
 * model per run, bounded by this rule's own per-FQCN cache.
 *
 * **Every file the map is read from is declared to the result cache**, through
 * `DependencyTracker::trackFileDependency()`. PHPStan re-analyses a file when
 * what a file it depends on DECLARES changes, signatures and PHPDocs but not a
 * method body or a property default, so a cast added to the model, an ancestor
 * or a trait would otherwise leave every unchanged write site to it reported
 * clean from the cache.
 *
 * **What it does with them is PHP's own resolution, not a merge.** Laravel
 * builds the effective map once — `array_merge($this->casts, $this->casts())`
 * in `HasAttributes::initializeHasAttributes()` — and the two halves resolve
 * differently:
 *
 *   - `$casts` is a PROPERTY: exactly ONE declaration survives, the most
 *     derived, REPLACING an ancestor's default rather than merging with it, and
 *     a class-declared default replacing a trait-imported one.
 *   - `casts()` is a METHOD read by a SINGLE virtual dispatch: only the nearest
 *     body runs. An ancestor's or a trait's body contributes NOTHING unless the
 *     body that runs calls `parent::casts()` AND captures the result — a bare
 *     `parent::casts();` statement changes nothing at runtime, so it must not
 *     extend the walk either.
 *
 * The method half therefore beats the property half on a shared column,
 * whatever order the two appear in the file.
 *
 * **Which body runs is resolved by REFLECTION, not by searching the source.**
 * `getNativeReflection()->getMethod('casts')` is the declaration PHP would
 * dispatch, and its file and start line locate it exactly — through a trait, and
 * through a trait ADAPTATION. A first-match walk over the imported traits gets
 * `use A, B { B::casts insteadof A; }` wrong whenever the excluded trait is
 * listed first, and an `as` alias the same way. The PROPERTY half does walk the
 * declaration chain, and that is PHP's answer there: adaptations are method-only,
 * and two sources declaring `$casts` with different defaults is a fatal error
 * rather than an ambiguity.
 *
 * A body with SEVERAL returns has no single static answer, so every branch is
 * read and the union taken — a column some branch casts as a credential IS cast
 * on that path. Where branches disagree about the same column the CREDENTIAL
 * cast wins, because source order is not a fact about which branch runs.
 * WITHIN one return, order IS the fact: a key the parent's map overwrites —
 * `['password' => 'string', ...parent::casts()]`, `array_merge([…],
 * parent::casts())`, `parent::casts() + […]` — keeps the parent's cast, and a
 * variable holds the value of its last straight-line assignment. What the rule
 * cannot place — a variable reassigned inside a branch or loop, a helper call —
 * keeps every credential cast that could reach it: FAIL CLOSED, never parent
 * under child, the direction in which a credential cast would silently lose.
 *
 * Why this is spelled out at this length: merging every declaration in the
 * ancestry and letting the leaf win reads plausible and was wrong on NINE of the
 * twenty-three shapes `CastDispatchShapes.php` first held — eight inventing a
 * credential cast the model does not have, the ninth calling a readable
 * declaration unreadable, each masked in the obvious fixtures by a key
 * collision. Resolving the method half by first match over the imported traits
 * instead is wrong on two OTHERS, which is the point of keeping shapes for both
 * mistakes: a table that only refutes the reading you have already abandoned
 * measures nothing. The test beside that fixture computes its expectation from
 * PHP itself rather than from anyone's reading of Laravel.
 *
 * A cast map composed rather than returned literally is READ, not missed:
 * `return array_merge(parent::casts(), ['password' => 'hashed']);` and
 * `return [...parent::casts(), 'password' => 'hashed'];` both contribute their
 * literal AND capture the parent's map, so the chain walk continues upward and
 * the merged map is complete. A bare `return parent::casts();` carries no
 * literal at all and needs none, for the same reason, and one assigned to a
 * variable first (`$c = parent::casts(); return array_merge($c, […]);`) counts
 * too — what does NOT count is a call whose result is discarded. Array literals are collected from anywhere inside a returned
 * expression — but never from inside an already-collected array, so a
 * nested-array cast value stays a value rather than becoming a second cast map.
 *
 * Failure modes are each reported under their OWN identifier, because MISSING,
 * FAILED and MISCONFIGURED must not arrive as the same (silent) outcome, and
 * each has a different remediation:
 *
 *   - **`…modelSourceUnreadable`** — a declaring source whose PHP cannot be
 *     located or parsed. Fix the source.
 *   - **`…castMapIncomplete`** — the source WAS read, but the declaration it
 *     carries cannot be interpreted as a map. TWO shapes reach it. Either a
 *     `casts()` return or a `$casts` default carries no array literal at all
 *     (`return self::CASTS;`, `return $this->buildCasts();`) — restate the
 *     credential columns literally. Or the `casts()` body carries no `return`
 *     whatsoever, which no valid PHP can, since the method declares an `array`
 *     return type: the source handed to this rule is then not the source that
 *     runs, and the remediation is the analysis WIRING (see the parser
 *     constraint above), not the model.
 *   - **`…configuredModelMissing`** — `credentialCastTableModels` maps a table
 *     to a class that does not exist. Fix the parameter. Reachable only from the
 *     config map: an FQCN taken from a resolved generic type always exists.
 *
 * All are reported REGARDLESS of the payload, because with an incomplete map
 * the rule cannot claim the payload is clean. Treating any of them as "declares
 * no casts" would fail OPEN on exactly the models this rule exists to guard,
 * and would make MISSING indistinguishable from FAILED.
 *
 * A cast counts as credential-bearing when its caster — the part before the
 * first colon, as Laravel's `parseCasterClass()` reads it — is `hashed`,
 * `encrypted` (`encrypted`, `encrypted:array`, `encrypted:collection`,
 * `encrypted:object`), or an encrypting class cast (`AsEncryptedArrayObject`,
 * `AsEncryptedCollection`, written as `::class` or as a string, with or
 * without arguments). A class cast encrypts on the model path exactly as the
 * string form does, and a builder write bypasses it the same way.
 *
 * Suppression: standard PHPStan inline-ignore mechanism on the rule's
 * identifier `forbidCredentialCastBypass.castBypassedByBuilderWrite`.
 *
 * Out of scope. Every entry is an accepted false NEGATIVE — a write this rule
 * knowingly stays silent on. Nothing may be parked here to excuse a false
 * POSITIVE: a rule that invents a credential cast blocks a correct write, and on
 * a security rule that spends the gate's authority faster than a missed catch.
 *
 *   - **A cast value built by a call** — `AsEncryptedCollection::of(X::class)`,
 *     `AsCollection::using(…)`, a concatenation. The caster is not a literal,
 *     so the column reads as uncast by this declaration, and an earlier
 *     declaration's cast on it survives in the map.
 *   - **Dynamic payloads and dynamic keys** — not a constant array type, so
 *     the keys are not statically known.
 *   - **`upsert()`'s third argument** (the update-column list) — its column
 *     names are VALUES, not keys, and every column named there must already
 *     appear in the row payload this rule does read.
 *   - **A `DB::table('…')` builder hoisted into a variable** — `$q =
 *     DB::table('users'); $q->update([...]);`. The chain walk needs the
 *     `table('…')` literal, and the variable's TYPE is a bare
 *     `Illuminate\Database\Query\Builder` that carries no table name, so once
 *     the builder is behind a variable there is nothing left to resolve. Chain
 *     forms ARE covered, including `DB::connection('…')->table('…')` and any
 *     number of intermediate hops. This is a limitation of the query builder's
 *     type, not of the walk.
 *   - **Static-magic builder entry** (`Model::where(...)->update([...])`
 *     without larastan) — plain PHPStan cannot type `Model::__callStatic`, so
 *     the receiver resolves to an error type and the rule declines. Consumers
 *     running larastan get `Builder<TModel>` there and the rule fires normally;
 *     `Model::query()->…` resolves on plain PHPStan either way.
 *   - **Raw SQL** (`DB::update('update users set …')`) — no payload array.
 *   - **A composition mixing a readable contributor with a dynamic one** —
 *     `return array_merge($this->dynamicCasts(), ['password' => 'hashed']);`, or
 *     `array_merge(parent::casts(), self::EXTRA_CASTS)`. The literal and the
 *     parent chain ARE read, so the map is not reported as incomplete, and
 *     whatever the dynamic half contributes stays invisible. Reporting here
 *     would mean flagging every model that composes at all, including the ones
 *     read in full; the readable half being covered is the honest limit.
 *   - **Casts added at RUNTIME through `mergeCasts()` / `withCasts()`** — no
 *     declaration exists to read, so a column cast only that way is invisible.
 *     Documented rather than diagnosed on measured grounds: across the war-room
 *     fleet `mergeCasts()` appears in application code exactly once, inside a
 *     copy-pasted `newInstance()` override propagating a map this rule already
 *     reads, and `withCasts()` once, on a non-credential column and query-time
 *     only. A diagnostic keyed on those calls would have no true positive to
 *     find today and one false positive to produce.
 *
 * @phpstan-type CastValue array{alts: list<array<string, string>>|null, union: array<string, string>, sourced: bool}
 *
 * @implements Rule<MethodCall>
 */
final class ForbidCredentialCastBypassRule implements Rule
{
    private const string IDENTIFIER = 'forbidCredentialCastBypass.castBypassedByBuilderWrite';

    /**
     * Reported when a declaring source could not be read, so the cast map is
     * INCOMPLETE and the rule cannot vouch for the payload. A distinct
     * identifier because MISSING and FAILED must not arrive as the same
     * (silent) outcome — a consumer can suppress this one alone without
     * disarming the real check.
     */
    private const string UNREADABLE_IDENTIFIER = 'forbidCredentialCastBypass.modelSourceUnreadable';

    /**
     * Reported when a declaring source WAS read but one of its cast
     * declarations could not be interpreted — a `casts()` return or a `$casts`
     * default that contributes no array literal at all (`return self::CASTS;`,
     * `return $this->buildCasts();`). Distinct from UNREADABLE_IDENTIFIER
     * because the remediation is different: the file is fine, the declaration
     * shape is what this rule cannot read, and restating the credential columns
     * in literal form fixes it. Composition forms that DO carry a literal
     * (`array_merge(parent::casts(), [...])`, `[...parent::casts(), ...]`) are
     * read, not reported.
     */
    private const string INCOMPLETE_IDENTIFIER = 'forbidCredentialCastBypass.castMapIncomplete';

    /**
     * Reported when `credentialCastTableModels` maps a table to a class that
     * does not exist. A typo or a stale rename would otherwise be
     * indistinguishable from "this table is not mapped", which silently and
     * permanently disarms the rule for every write on that table — the same
     * fail-open shape UNREADABLE_IDENTIFIER exists to prevent, arriving through
     * the configuration instead of the source.
     */
    private const string CONFIG_IDENTIFIER = 'forbidCredentialCastBypass.configuredModelMissing';

    /**
     * Builder write verbs that ship their payload to SQL without routing
     * through `Model::setAttribute()`, mapped to the payload SLOTS carrying a
     * `column => value` array — each slot the parameter's NAME and its position,
     * because a named argument does not sit at its position once an earlier
     * optional parameter is skipped.
     *
     * `create` / `updateOrCreate` / `firstOrCreate` / `createOrFirst` are
     * deliberately absent — they build and `save()` a model, so casts fire.
     *
     * Keys are lower-case because PHP dispatches a method case-insensitively
     * and the lookup folds the written identifier to match: `->UPDATE([…])`
     * writes the same row as `->update([…])` (WR-2188).
     *
     * @var array<string, list<array{0: string, 1: int}>>
     */
    private const array WRITE_METHODS = [
        'update' => [['values', 0]],
        'insert' => [['values', 0]],
        'insertorignore' => [['values', 0]],
        'insertgetid' => [['values', 0]],
        'upsert' => [['values', 0]],
        'updateorinsert' => [['attributes', 0], ['values', 1]],
        // Postgres-only builder writes that take a payload like `update()` and
        // reach SQL by the same route. Absent from `Eloquent\Builder`, but its
        // `__call` forwards them, so a model query reaches them too.
        'updatefrom' => [['values', 0]],
        'insertorignorereturning' => [['values', 0]],
        // The increment family ships an EXTRA payload to SQL by the same route:
        // `Query\Builder::incrementEach()` is literally
        // `update(array_merge($columns, $extra))`, and `increment()` /
        // `decrement()` delegate to it. A credential column named in either
        // array lands raw in the column with no model in the path.
        'increment' => [['extra', 2]],
        'decrement' => [['extra', 2]],
        'incrementeach' => [['columns', 0], ['extra', 1]],
        'decrementeach' => [['columns', 0], ['extra', 1]],
        // `Eloquent\Builder::incrementOrCreate()` routes its `$attributes`
        // through `firstOrCreate()` — a model save, so casts fire there and it
        // is deliberately NOT read — then hands `$extra` to `Model::increment()`.
        'incrementorcreate' => [['extra', 4]],
        // Model-only, re-exposed through `Model::__call`. Same payload slot as
        // their loud counterparts.
        'incrementquietly' => [['extra', 2]],
        'decrementquietly' => [['extra', 2]],
        'incrementeachquietly' => [['columns', 0], ['extra', 1]],
        'decrementeachquietly' => [['columns', 0], ['extra', 1]],
    ];

    /**
     * The verbs whose payload bypasses casts even on a MODEL receiver, so the
     * receiver type gate must NOT exclude them.
     *
     * `Model::increment()` is `protected`, but `Model::__call()` names all eight
     * explicitly and forwards to them, so `$model->increment(…)` is reachable
     * from anywhere. `Model::incrementOrDecrement()` then casts the in-memory
     * attribute through `forceFill($extra)` and passes the SAME `$extra`,
     * uncast, to the query builder — so the object is right and the row is
     * plaintext. Verified against `Illuminate\Database\Eloquent\Model`.
     * Lower-case, matched against the folded verb.
     *
     * @var list<string>
     */
    private const array MODEL_BYPASSING_METHODS = [
        'increment',
        'decrement',
        'incrementeach',
        'decrementeach',
        'incrementquietly',
        'decrementquietly',
        'incrementeachquietly',
        'decrementeachquietly',
    ];

    /** Fluent-chain calls that set the write's table; `from()` replaces the one `table()` set. */
    private const array TABLE_SETTING_METHODS = ['table', 'from'];

    private const array UNNAMED_TABLE_SETTING_METHODS = ['fromsub', 'fromraw'];

    /**
     * The member name Eloquent reads casts from — the same string names the
     * `casts()` method and the `$casts` property, which is why both halves of
     * `declaredPropertyCasts()` and `dispatchedMethodCasts()` match on it. A
     * method name is compared folded (PHP dispatches `CASTS()` as `casts()`), a
     * property name as written (property names are case-sensitive).
     */
    private const string CASTS_MEMBER = 'casts';

    /** Nested alternatives multiply; past this many a value turns WILD. */
    private const int MAX_ALTERNATIVES = 16;

    /** The caster that hashes the stored value one way. */
    private const string HASHED_CAST = 'hashed';

    /**
     * The caster behind `encrypted` and its `encrypted:array` /
     * `encrypted:collection` / `encrypted:object` variants.
     */
    private const string ENCRYPTED_CAST = 'encrypted';

    /**
     * Class casts whose caster encrypts on write. Pinned against the casts
     * `illuminate/database` ships by
     * `testEncryptingCastClassesMatchTheCastsLaravelShips`.
     *
     * @var list<string>
     */
    private const array ENCRYPTING_CAST_CLASSES = [
        AsEncryptedArrayObject::class,
        AsEncryptedCollection::class,
    ];

    /**
     * Cast resolutions already computed this run, keyed by model FQCN. A model
     * is parsed once even when a hundred call sites write to it.
     *
     * @var array<string, array{casts: array<string, string>, encrypted: list<string>, unreadable: list<string>, incomplete: list<string>, missing: bool, files: list<string>}>
     */
    private array $castCache = [];

    /**
     * Per-SOURCE `$casts` property declarations already read this run, keyed by
     * class-or-trait FQCN. The property walk visits every ancestor and its
     * traits, and one model is written to from many call sites.
     *
     * @var array<string, array{property: array<string, string>|null, complete: bool}|null>
     */
    private array $declarationCache = [];

    /**
     * @param array<string, string> $credentialCastTableModels map of raw table
     *                                                         name to model
     *                                                         FQCN, used ONLY
     *                                                         to resolve
     *                                                         `DB::table('…')`
     *                                                         chains, which
     *                                                         carry no model in
     *                                                         their type. Empty
     *                                                         by default — an
     *                                                         unmapped table is
     *                                                         silent, never
     *                                                         guessed.
     */
    public function __construct(
        private ReflectionProvider $reflectionProvider,
        private Parser $parser,
        private array $credentialCastTableModels = [],
    ) {}

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier) {
            return [];
        }

        // The written identifier is what the error names; the folded one is
        // what PHP dispatches on.
        $method = $node->name->toString();
        $folded = $node->name->toLowerString();

        if (!array_key_exists($folded, self::WRITE_METHODS)) {
            return [];
        }

        $modelFqcns = $this->resolveModels($node, $scope, $folded);

        if ($modelFqcns === []) {
            return [];
        }

        $columns = $this->payloadColumns($node, $scope, self::WRITE_METHODS[$folded]);
        $errors = [];

        foreach ($modelFqcns as $modelFqcn) {
            $resolution = $this->castResolutionFor($modelFqcn);

            foreach ($resolution['files'] as $file) {
                $scope->trackFileDependency($file);
            }

            // Reported REGARDLESS of the payload, and deliberately: when a
            // declaring source could not be read, this rule does not know which
            // columns carry a credential cast, so it cannot say the payload is
            // clean. Staying silent here would be a fail-open on the one rule
            // whose whole value is catching a silent plaintext write.
            if ($resolution['missing']) {
                $errors[] = $this->buildConfiguredModelMissingError($node, $modelFqcn);
            }

            if ($resolution['unreadable'] !== []) {
                $errors[] = $this->buildUnreadableSourceError($node, $modelFqcn, $resolution['unreadable']);
            }

            if ($resolution['incomplete'] !== []) {
                $errors[] = $this->buildIncompleteCastMapError($node, $modelFqcn, $resolution['incomplete']);
            }

            foreach ($columns as $column) {
                if (!array_key_exists($column, $resolution['casts'])) {
                    continue;
                }

                $errors[] = $this->buildError($node, $modelFqcn, $column, $resolution['casts'][$column], $method);
            }
        }

        return $errors;
    }

    /**
     * The attributes of `$modelFqcn` whose effective cast ENCRYPTS the stored
     * value — `encrypted`, an `encrypted:` variant, or one of
     * `ENCRYPTING_CAST_CLASSES` — resolved by the same declaration walk this
     * rule's write check uses, so the answer follows PHP's cast resolution: a
     * later class cast replaces an earlier string cast on the same column.
     * `hashed` is not included: a one-way hash is not a secret that can be
     * read back.
     *
     * A declaring source that cannot be read contributes nothing, so a model
     * whose casts cannot be read at all yields an empty list; this rule
     * reports that source on every builder write to the model.
     *
     * @return list<string>
     */
    public function encryptedAttributesOf(string $modelFqcn): array
    {
        return $this->castResolutionFor($modelFqcn)['encrypted'];
    }

    /**
     * Whether some declaration of the model's casts could not be read, so its
     * encrypted attributes may be missing from `encryptedAttributesOf()`.
     */
    public function castMapUnreadable(string $modelFqcn): bool
    {
        $resolution = $this->castResolutionFor($modelFqcn);

        return $resolution['unreadable'] !== [] || $resolution['incomplete'] !== [];
    }

    /**
     * @return list<string>
     */
    public function castSourceFilesOf(string $modelFqcn): array
    {
        return $this->castResolutionFor($modelFqcn)['files'];
    }

    /**
     * Every model whose table this write could target — normally one, more when
     * the receiver's type is a UNION. Empty when no model can be established
     * statically.
     *
     * A `Model` receiver returns nothing on purpose: the model path fires casts
     * and is the remediation, not the violation.
     *
     * A union is checked branch by branch rather than collapsed to its first
     * member. `Builder<User>|Builder<AuditLog>` is two different cast maps, and
     * picking one to speak for both is wrong in both directions — it misses a
     * credential the other branch casts, and it reports one the branch in hand
     * does not. Two errors on one line for a genuinely ambiguous receiver is the
     * honest answer: each branch is a real write.
     *
     * The union is split before any receiver type is asked about it: no single
     * type holds `Builder<User>|HasMany<User, …>` or `User|Builder<User>`.
     *
     * @return list<string>
     */
    private function resolveModels(MethodCall $node, Scope $scope, string $method): array
    {
        $receiverType = TypeCombinator::removeNull($scope->getType($node->var));
        $models = [];

        foreach ($receiverType instanceof UnionType ? $receiverType->getTypes() : [$receiverType] as $branch) {
            foreach ($this->modelsOfBranch($branch, $node, $method) as $model) {
                $models[$model] = true;
            }
        }

        return array_keys($models);
    }

    /**
     * @return list<string>
     */
    private function modelsOfBranch(Type $branch, MethodCall $node, string $method): array
    {
        if ((new ObjectType(Model::class))->isSuperTypeOf($branch)->yes()) {
            // The model path fires casts for every verb EXCEPT these — see
            // MODEL_BYPASSING_METHODS. This is the one place the receiver type
            // gate is not sufficient on its own.
            if (!in_array($method, self::MODEL_BYPASSING_METHODS, true)) {
                return [];
            }

            return array_map(
                static fn(ClassReflection $classReflection): string => $classReflection->getName(),
                $branch->getObjectClassReflections(),
            );
        }

        if (
            (new ObjectType(EloquentBuilder::class))->isSuperTypeOf($branch)->yes()
            || (new ObjectType(Relation::class))->isSuperTypeOf($branch)->yes()
        ) {
            return $this->modelsFromGenerics($branch);
        }

        if (!(new ObjectType(QueryBuilder::class))->isSuperTypeOf($branch)->yes()) {
            return [];
        }

        $fromTable = $this->modelFromChainTable($node->var);

        return $fromTable === null ? [] : [$fromTable];
    }

    /**
     * The models named by `Builder<TModel>` / `Relation<TRelatedModel, …>`
     * generic arguments — per union branch, the first argument that is a Model
     * subtype. For a relation `TRelatedModel` comes first, and it is the model
     * whose table the write targets, so one reading serves both shapes.
     *
     * @return list<string>
     */
    private function modelsFromGenerics(Type $receiverType): array
    {
        $modelType = new ObjectType(Model::class);
        $models = [];

        foreach ($receiverType->getObjectClassReflections() as $classReflection) {
            // The ACTIVE template map holds the arguments this particular
            // instance was parameterized with, in template-declaration order —
            // `TModel` for a Builder, `TRelatedModel` first for a Relation.
            foreach ($classReflection->getActiveTemplateTypeMap()->getTypes() as $typeArgument) {
                if (!$modelType->isSuperTypeOf($typeArgument)->yes()) {
                    continue;
                }

                $referenced = $typeArgument->getReferencedClasses();

                if ($referenced === []) {
                    continue;
                }

                $models[$referenced[0]] = true;

                // One model per branch: the remaining template arguments of a
                // Relation (TDeclaringModel, …) are not write targets.
                break;
            }
        }

        return array_keys($models);
    }

    /**
     * Walk the fluent chain back to the nearest call that sets the table —
     * `table('…')` or `from('…')` with a string-literal argument — and look the
     * table name up in the configured map. An unmapped table, a non-literal
     * argument, a `fromSub()` or `fromRaw()` nearer than either, or no such call
     * at all yield null — the rule declines rather than guessing a model from a
     * table name.
     */
    private function modelFromChainTable(Expr $receiver): ?string
    {
        $current = $receiver;

        while ($current instanceof MethodCall || $current instanceof StaticCall) {
            $name = $current->name instanceof Identifier ? $current->name->toLowerString() : null;

            if (in_array($name, self::TABLE_SETTING_METHODS, true)) {
                return $this->mappedModelForTableArg($current);
            }

            if (in_array($name, self::UNNAMED_TABLE_SETTING_METHODS, true)) {
                return null;
            }

            if ($current instanceof MethodCall) {
                $current = $current->var;

                continue;
            }

            // A StaticCall is the chain root — its own arguments were inspected
            // above, and there are no earlier hops to walk.
            return null;
        }

        return null;
    }

    private function mappedModelForTableArg(MethodCall|StaticCall $call): ?string
    {
        if (!isset($call->args[0]) || !$call->args[0] instanceof Node\Arg) {
            return null;
        }

        $value = $call->args[0]->value;

        if (!$value instanceof String_) {
            return null;
        }

        return $this->credentialCastTableModels[$value->value] ?? null;
    }

    /**
     * Distinct column names appearing as keys in the payload arguments named by
     * `$payloadSlots`. Only constant array types are read; anything else
     * contributes nothing.
     *
     * Deduplicated on purpose: a multi-row `insert([['password' => …],
     * ['password' => …]])` names one offending column at one call site, and
     * reporting it once per row would put N identical errors on one line.
     *
     * @param list<array{0: string, 1: int}> $payloadSlots
     *
     * @return list<string>
     */
    private function payloadColumns(MethodCall $node, Scope $scope, array $payloadSlots): array
    {
        $seen = [];

        foreach ($payloadSlots as [$name, $position]) {
            foreach ($this->slotTypes($node, $scope, $name, $position) as $type) {
                foreach ($this->constantArrayKeys($type) as $column) {
                    $seen[$column] = true;
                }
            }
        }

        return array_keys($seen);
    }

    /**
     * The types that may reach one payload slot, addressed by NAME and by
     * position.
     *
     * A named argument does not sit at its parameter's position:
     * `increment('votes', extra: [...])` puts the payload at index 1, so reading
     * index 2 finds nothing and the write passes silently. Since PHP 8.0 any
     * caller may name any argument, so a position-only reading is a
     * false-negative generator on every verb here — and on the increment family
     * especially, whose payload is the THIRD parameter and whose second
     * (`$amount`) has a default worth skipping.
     *
     * An unpacked argument is one `Arg` whose value fills as many parameters as
     * it has elements, so the slot's type comes from inside it: a string key
     * names a parameter, and integer keys fill positions in ELEMENT ORDER,
     * whatever their values, because PHP renumbers them when it unpacks.
     *
     * @return list<Type>
     */
    private function slotTypes(MethodCall $node, Scope $scope, string $name, int $position): array
    {
        $types = [];
        $named = new ConstantStringType($name);
        // Every position the next positional argument may start at, plus the
        // first of an open run that a spread of unknown length leaves behind.
        // A start past the slot can no longer reach it and is dropped.
        $starts = [0];
        $openFrom = null;

        foreach ($node->getArgs() as $argument) {
            if ($argument->name !== null) {
                if ($argument->name->toString() === $name) {
                    $types[] = $scope->getType($argument->value);
                }

                continue;
            }

            $type = $scope->getType($argument->value);

            if (!$argument->unpack) {
                if (in_array($position, $starts, true)) {
                    $types[] = $type;
                }

                $starts = self::startsUpTo(array_map(static fn(int $start): int => $start + 1, $starts), $position);

                continue;
            }

            if (!$type->hasOffsetValueType($named)->no()) {
                $types[] = $type->getOffsetValueType($named);
            }

            if (!$type->isConstantArray()->yes()) {
                // String keys bind by name, so a spread with no integer key
                // fills no position.
                if ($type->getIterableKeyType()->isInteger()->no()) {
                    continue;
                }

                $reach = $openFrom === null ? $starts : [...$starts, $openFrom];

                if ($reach !== []) {
                    $types[] = $type->getIterableValueType();
                    $openFrom = min($reach);
                }

                $starts = [];

                continue;
            }

            $nextStarts = [];
            $nextOpenFrom = [];

            foreach ($type->getConstantArrays() as $array) {
                foreach ($array->getAllArrays() as $shape) {
                    [$values, $tail] = $this->positionalElements($shape);
                    $count = count($values);
                    $at = static fn(int $offset): array => $shape->isKeyOrderKnown() ? [$values[$offset]] : $values;

                    foreach ($starts as $start) {
                        if ($position - $start < $count) {
                            $types = [...$types, ...$at($position - $start)];
                        } elseif ($tail !== null) {
                            $types[] = $tail;
                        }

                        if ($tail === null) {
                            $nextStarts[] = $start + $count;
                        } else {
                            $nextOpenFrom[] = $start + $count;
                        }
                    }

                    if ($openFrom === null) {
                        continue;
                    }

                    for ($offset = 0; $offset < $count && $openFrom + $offset <= $position; $offset++) {
                        $types = [...$types, ...$at($offset)];
                    }

                    if ($tail !== null && $openFrom + $count <= $position) {
                        $types[] = $tail;
                    }

                    $nextOpenFrom[] = $openFrom + $count;
                }
            }

            $starts = self::startsUpTo(array_unique($nextStarts), $position);
            $openFrom = $nextOpenFrom === [] || min($nextOpenFrom) > $position ? null : min($nextOpenFrom);
        }

        return $types;
    }

    /**
     * @param array<int> $starts
     *
     * @return array<int>
     */
    private static function startsUpTo(array $starts, int $position): array
    {
        return array_filter($starts, static fn(int $start): bool => $start <= $position);
    }

    /**
     * The values of `$shape`'s integer-keyed elements in element order, and the
     * value type of an unsealed shape's integer-keyed tail, which may hold any
     * number of further elements.
     *
     * @return array{0: list<Type>, 1: ?Type}
     */
    private function positionalElements(ConstantArrayType $shape): array
    {
        $values = [];
        $valueTypes = $shape->getValueTypes();

        foreach ($shape->getKeyTypes() as $index => $keyType) {
            if ($keyType->isInteger()->yes()) {
                $values[] = $valueTypes[$index];
            }
        }

        $unsealed = $shape->isUnsealed()->yes() ? $shape->getUnsealedTypes() : null;

        return [$values, $unsealed === null || $unsealed[0]->isInteger()->no() ? null : $unsealed[1]];
    }

    /**
     * String keys of a constant array type. A list of constant arrays (the
     * `insert([[…], […]])` / `upsert` row shape) is recognised by having no
     * string keys of its own while every value is itself a constant array, and
     * is descended into.
     *
     * @return list<string>
     */
    private function constantArrayKeys(Type $type): array
    {
        $columns = [];

        foreach ($type->getConstantArrays() as $constantArray) {
            foreach ($this->keysOfConstantArray($constantArray) as $column) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    /**
     * @return list<string>
     */
    private function keysOfConstantArray(ConstantArrayType $type): array
    {
        $columns = [];
        $nested = [];

        foreach ($type->getKeyTypes() as $index => $keyType) {
            $constantStrings = $keyType->getConstantStrings();

            if ($constantStrings !== []) {
                $columns[] = $constantStrings[0]->getValue();

                continue;
            }

            $valueType = $type->getValueTypes()[$index] ?? null;

            if ($valueType !== null) {
                foreach ($valueType->getConstantArrays() as $row) {
                    $nested[] = $row;
                }
            }
        }

        // A payload is EITHER a `column => value` map or a list of such maps.
        // Descending into rows only when the outer array contributed no column
        // names of its own keeps a map with one array-valued column (a `json`
        // cast written as an array) from being misread as a row list.
        if ($columns !== []) {
            return $columns;
        }

        foreach ($nested as $row) {
            foreach ($this->keysOfConstantArray($row) as $column) {
                $columns[] = $column;
            }
        }

        return $columns;
    }

    /**
     * The model's credential-bearing casts as `column => cast`, resolved the way
     * PHP and Laravel actually resolve them, plus the declaring sources whose
     * PHP could not be read or interpreted. Memoized per FQCN.
     *
     * Laravel builds the effective map exactly once, in
     * `HasAttributes::initializeHasAttributes()`:
     *
     *     $this->casts = array_merge($this->casts, $this->casts());
     *
     * Two halves, two DIFFERENT PHP resolution rules, and reading either as a
     * merge across every declaration produces a FALSE POSITIVE on a column the
     * model does not cast:
     *
     *   - `$casts` is a PROPERTY. Exactly ONE declaration survives — the most
     *     derived — and a redeclaration REPLACES the ancestor's default rather
     *     than merging with it. A class-declared default likewise replaces a
     *     trait-imported one.
     *   - `casts()` is a METHOD, and reading it is a SINGLE virtual dispatch.
     *     Only the nearest declaration's body runs. An ancestor's or a trait's
     *     body contributes NOTHING unless the body that does run calls
     *     `parent::casts()` — the one construct that makes an ancestor's map
     *     part of the answer, and the only reason to walk upward at all.
     *
     * Because the merge puts `casts()` second, the method half beats the
     * property half for any column both declare — regardless of the order the
     * two appear in the source file.
     *
     * Why not "merge every declaration, leaf wins": see the class docblock.
     *
     * @return array{casts: array<string, string>, encrypted: list<string>, unreadable: list<string>, incomplete: list<string>, missing: bool, files: list<string>}
     */
    private function castResolutionFor(string $modelFqcn): array
    {
        if (array_key_exists($modelFqcn, $this->castCache)) {
            return $this->castCache[$modelFqcn];
        }

        $empty = ['casts' => [], 'encrypted' => [], 'unreadable' => [], 'incomplete' => [], 'missing' => false, 'files' => []];
        $this->castCache[$modelFqcn] = $empty;

        // The class cannot be absent on the GENERIC path — that FQCN came out
        // of a resolved type — so this branch is reachable only from the
        // `credentialCastTableModels` map, where it means the configured class
        // does not exist. Returning the "no mapping" answer here would let a
        // typo disarm the rule permanently and silently.
        if (!$this->reflectionProvider->hasClass($modelFqcn)) {
            $resolution = ['casts' => [], 'encrypted' => [], 'unreadable' => [], 'incomplete' => [], 'missing' => true, 'files' => []];
            $this->castCache[$modelFqcn] = $resolution;

            return $resolution;
        }

        $classReflection = $this->reflectionProvider->getClass($modelFqcn);
        $chain = $this->declarationChain($classReflection);

        $unreadable = [];
        $incomplete = [];

        $casts = array_merge(
            $this->propertyCasts($chain, $unreadable, $incomplete),
            $this->dispatchedMethodCasts($classReflection, $unreadable, $incomplete),
        );

        $credentialCasts = [];
        $encrypted = [];
        $files = [];

        foreach ($chain as $link) {
            foreach ($link['sources'] as $source) {
                $file = $source->getFileName();

                if ($file !== null) {
                    $files[] = $file;
                }
            }
        }

        foreach ($casts as $column => $cast) {
            if ($this->isCredentialCast($cast)) {
                $credentialCasts[$column] = $cast;
            }

            if ($this->isEncryptingCast($cast)) {
                $encrypted[] = $column;
            }
        }

        $resolution = [
            'casts' => $credentialCasts,
            'encrypted' => $encrypted,
            // Both halves walk the same sources, so a source that cannot be
            // read is reached twice and would otherwise be named twice in one
            // message.
            'unreadable' => array_values(array_unique($unreadable)),
            'incomplete' => array_values(array_unique($incomplete)),
            'missing' => false,
            'files' => $files,
        ];
        $this->castCache[$modelFqcn] = $resolution;

        return $resolution;
    }

    /**
     * Every source that could carry a cast declaration, in PHP's own
     * member-resolution order: nearest ancestor first and, within one ancestor,
     * the class body before the traits it imports.
     *
     * The walk stops AT `Illuminate\Database\Eloquent\Model`. The framework's
     * own `$casts = []` and `casts(): array { return []; }` contribute nothing,
     * so parsing vendor source to discover that is wasted work — and it keeps
     * the rule from reporting the framework as an unreadable declaring source
     * on a consumer tree that ships no vendor PHP.
     *
     * @return list<array{class: ClassReflection, sources: list<ClassReflection>}>
     */
    private function declarationChain(ClassReflection $classReflection): array
    {
        $chain = [];

        foreach ([$classReflection, ...$classReflection->getParents()] as $ancestor) {
            if ($ancestor->getName() === Model::class) {
                break;
            }

            $chain[] = [
                'class' => $ancestor,
                'sources' => [$ancestor, ...$this->importedTraits($ancestor)],
            ];
        }

        return $chain;
    }

    /**
     * The traits ONE class-like imports, depth first, the importing trait before
     * the traits it imports itself — PHP's precedence, since a trait's own
     * member beats one it pulled in.
     *
     * Measured, and the reason this is hand-rolled rather than
     * `ClassReflection::getTraits(true)`: that helper walks the PARENT CHAIN as
     * well, so a model importing no traits at all reports twelve of them —
     * Laravel's own `HasAttributes` among them, which declares BOTH
     * `$casts = []` and `casts(): array`. Under a resolution that stops at the
     * first declaration it finds, inheriting the framework's empty declaration
     * into every subclass silently answers "this model casts nothing".
     *
     * @param array<string, true> $seen guards a diamond import, where two
     *                                  imported traits pull in a third
     *
     * @return list<ClassReflection>
     */
    private function importedTraits(ClassReflection $classReflection, array &$seen = []): array
    {
        $traits = [];

        foreach ($classReflection->getTraits() as $trait) {
            $name = $trait->getName();

            if (array_key_exists($name, $seen)) {
                continue;
            }

            $seen[$name] = true;
            $traits[] = $trait;

            foreach ($this->importedTraits($trait, $seen) as $nested) {
                $traits[] = $nested;
            }
        }

        return $traits;
    }

    /**
     * The ONE `$casts` property default that survives PHP's property
     * resolution: the most derived declaration, class body before trait,
     * replacing rather than merging whatever an ancestor declared.
     *
     * Two traits declaring `$casts` with different defaults, or a class
     * redeclaring a trait's with a different default, is a PHP FATAL
     * ("definition differs and is considered incompatible"), so an ambiguous
     * property cannot reach this walk from valid code.
     *
     * @param list<array{class: ClassReflection, sources: list<ClassReflection>}> $chain
     * @param list<string>                                                        $unreadable
     * @param list<string>                                                        $incomplete
     *
     * @return array<string, string>
     */
    private function propertyCasts(array $chain, array &$unreadable, array &$incomplete): array
    {
        foreach ($chain as $entry) {
            foreach ($entry['sources'] as $source) {
                $declared = $this->declaredPropertyCasts($source);

                if ($declared === null) {
                    $unreadable[] = $source->getName();

                    continue;
                }

                if ($declared['property'] === null) {
                    continue;
                }

                if (!$declared['complete']) {
                    $incomplete[] = $source->getName();
                }

                return $declared['property'];
            }
        }

        return [];
    }

    /**
     * The map a `$model->casts()` call would actually produce.
     *
     * The declaration that runs is resolved by REFLECTION, not by searching the
     * ancestry: `getNativeReflection()->getMethod('casts')` is the method PHP
     * would dispatch, and its `getFileName()` / `getStartLine()` locate that
     * body exactly — through a trait, and through a trait ADAPTATION. Verified:
     * on `use A, B { B::casts insteadof A; }` reflection points at B's body,
     * which a first-match walk over the imported traits gets wrong whenever the
     * excluded trait is listed first. An `as` alias has the same shape.
     *
     * The walk continues upward only when the body that runs uses
     * `parent::casts()` — and then from the parent of the class that DECLARES
     * that body, not of the class the write targeted, because `parent::` inside
     * an inherited body resolves against that body's own class.
     *
     * @param list<string> $unreadable
     * @param list<string> $incomplete
     *
     * @return array<string, string>
     */
    private function dispatchedMethodCasts(
        ClassReflection $classReflection,
        array &$unreadable,
        array &$incomplete,
    ): array {
        $bodies = [];
        $current = $classReflection;
        $visited = [];

        // BOUNDED, not merely guarded. The walk only ever moves upward, so the
        // ancestry depth is its ceiling — and an unbounded loop here would hang
        // the consumer's analysis with no error at all rather than reporting
        // something wrong. Mutation testing makes the difference visible: turning
        // the visited-guard `break` below into `continue` spins forever, which is
        // a timeout in CI and a mystery in a consumer's pipeline.
        $remaining = count($classReflection->getParents()) + 1;

        while ($current !== null && $remaining-- > 0) {
            $native = $current->getNativeReflection();

            if (!$native->hasMethod(self::CASTS_MEMBER)) {
                break;
            }

            $method = $native->getMethod(self::CASTS_MEMBER);
            $declaringClass = $method->getDeclaringClass()->getName();

            // Laravel's own `casts(): array { return []; }`. Reaching it means
            // nothing in the consumer's hierarchy declares one.
            if ($declaringClass === Model::class) {
                break;
            }

            // A `parent::casts()` chain cannot revisit a class; guard anyway so
            // a pathological hierarchy cannot spin here.
            if (array_key_exists($declaringClass, $visited)) {
                break;
            }

            $visited[$declaringClass] = true;

            $file = $method->getFileName();
            $node = $file === false
                ? null
                : $this->castsMethodNodeAt($file, $method->getStartLine());

            if ($node === null) {
                $unreadable[] = $declaringClass;

                break;
            }

            $bodies[$declaringClass] = $node;

            if (!$this->contributesParentCasts($node)) {
                break;
            }

            $current = $this->reflectionProvider->hasClass($declaringClass)
                ? $this->reflectionProvider->getClass($declaringClass)->getParentClass()
                : null;
        }

        $value = $this->exactValue([[]]);
        $readable = [];

        // Oldest body first: each body's `parent::casts()` evaluates to the
        // value the body below it in the walk produced.
        foreach (array_reverse($bodies, true) as $declaringClass => $body) {
            $readable[$declaringClass] = true;
            $value = $this->bodyValue($body, $value, $readable[$declaringClass]);
        }

        foreach (array_reverse($readable, true) as $declaringClass => $complete) {
            if (!$complete) {
                $incomplete[] = $declaringClass;
            }
        }

        return $value['union'];
    }

    /**
     * The `casts()` declaration whose body starts at `$line` in `$file`.
     *
     * Matched on the EXACT start line rather than by locating the class, because
     * the body that runs may live in a trait the class only imports — and after
     * an `insteadof` it is not even the first trait declaring it. Measured:
     * php-parser and PHP reflection agree on this line, docblock and attribute
     * included. No match means the source moved under us, which is a read
     * FAILURE and reported as one, never a silent empty map.
     */
    private function castsMethodNodeAt(string $file, false|int $line): ?ClassMethod
    {
        if ($line === false) {
            return null;
        }

        try {
            $stmts = $this->parser->parseFile($file);
        } catch (ParserErrorsException) {
            return null;
        }

        foreach ($this->castsMethodNodes($stmts) as $candidate) {
            if ($candidate->getStartLine() === $line) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Every `casts()` method declaration among parsed statements, at any depth —
     * one file can hold several classes and traits declaring it.
     *
     * @param array<Node> $nodes
     *
     * @return list<ClassMethod>
     */
    private function castsMethodNodes(array $nodes): array
    {
        $found = [];

        foreach ($nodes as $node) {
            if ($node instanceof ClassMethod && $node->name->toLowerString() === self::CASTS_MEMBER) {
                $found[] = $node;
            }

            foreach ($this->castsMethodNodes($this->childNodes($node)) as $nested) {
                $found[] = $nested;
            }
        }

        return $found;
    }

    /**
     * The value one `casts()` body returns, given what its `parent::casts()`
     * evaluates to. Its returns are alternatives; a WILD one keeps the parent's
     * credential casts if the body captures `parent::casts()` at all.
     *
     * @param CastValue $parent
     *
     * @return CastValue
     */
    private function bodyValue(ClassMethod $method, array $parent, bool &$complete): array
    {
        $returns = [];
        $sawReturn = false;

        $this->walkStatements($this->childNodes($method), [], $parent, $returns, $complete, $sawReturn);

        if (!$sawReturn) {
            $complete = false;
        }

        $value = $this->alternatives($returns);

        return $value['alts'] === null && $this->contributesParentCasts($method)
            ? $this->alternatives([$value, $parent, self::wildValue()])
            : $value;
    }

    /**
     * `$casts` extended by `$branch`, where a column the two disagree on keeps
     * whichever cast is a credential — the two are alternatives, not layers.
     *
     * @param array<string, string> $casts
     * @param array<string, string> $branch
     *
     * @return array<string, string>
     */
    private function unionPreferringCredentials(array $casts, array $branch): array
    {
        foreach ($branch as $column => $cast) {
            if (
                array_key_exists($column, $casts)
                && $this->isCredentialCast($casts[$column])
                && !$this->isCredentialCast($cast)
            ) {
                continue;
            }

            $casts[$column] = $cast;
        }

        return $casts;
    }

    /**
     * Whether this body's returned value actually DEPENDS on `parent::casts()`.
     *
     * A call whose result is thrown away — `parent::casts();` as a statement of
     * its own — contributes nothing at runtime, so inheriting the parent's map
     * on the strength of it invents casts the child does not have. Anything that
     * CAPTURES the result counts: returned directly, composed into a literal or
     * an `array_merge`, or assigned to a variable first.
     */
    private function contributesParentCasts(ClassMethod $method): bool
    {
        foreach ($this->childNodes($method) as $node) {
            if ($this->capturesParentCastsCall($node)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Node $node a node whose own context is NOT a discarded expression
     *                   statement
     */
    private function capturesParentCastsCall(Node $node): bool
    {
        if ($node instanceof FunctionLike || $node instanceof Class_) {
            return false;
        }

        // `parent::casts();` alone: the call is the whole statement, so its
        // result goes nowhere.
        if ($node instanceof Node\Stmt\Expression && $this->isParentCastsCall($node->expr)) {
            return false;
        }

        if ($this->isParentCastsCall($node)) {
            return true;
        }

        foreach ($this->childNodes($node) as $child) {
            if ($this->capturesParentCastsCall($child)) {
                return true;
            }
        }

        return false;
    }

    private function isParentCastsCall(Node $node): bool
    {
        return $node instanceof StaticCall
            && $node->class instanceof Node\Name
            && $node->class->toLowerString() === 'parent'
            && $node->name instanceof Identifier
            && $node->name->toLowerString() === self::CASTS_MEMBER;
    }

    /**
     * Whether a cast value means "the model layer transforms this on write":
     * `hashed`, or any cast `isEncryptingCast()` accepts.
     */
    private function isCredentialCast(string $cast): bool
    {
        return $this->casterOf($cast) === self::HASHED_CAST || $this->isEncryptingCast($cast);
    }

    /**
     * Whether a cast value encrypts the stored value: the `encrypted` caster in
     * any variant, or one of `ENCRYPTING_CAST_CLASSES` — matched as
     * `class_exists()` resolves a class name, ignoring a leading backslash and
     * case.
     */
    private function isEncryptingCast(string $cast): bool
    {
        $caster = $this->casterOf($cast);

        if ($caster === self::ENCRYPTED_CAST) {
            return true;
        }

        foreach (self::ENCRYPTING_CAST_CLASSES as $class) {
            if (strcasecmp(mb_ltrim($caster, '\\'), $class) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * The caster a cast value names — everything before the first colon, which
     * is how Laravel's `parseCasterClass()` splits `Caster:arguments`.
     */
    private function casterOf(string $cast): string
    {
        return explode(':', $cast, 2)[0];
    }

    /**
     * The `$casts` PROPERTY default declared by ONE source, read from its PHP
     * because a property default is not what reflection hands back on an
     * unconstructed analyser-side class.
     *
     * Property-only by design. The `casts()` METHOD half is resolved by
     * reflection in `dispatchedMethodCasts()`, which handles trait adaptations
     * a source walk cannot see. A property has no such adaptation — `insteadof`
     * and `as` are method-only, and two sources declaring `$casts` with
     * different defaults is a PHP fatal, not an ambiguity — so first-match over
     * the declaration chain IS PHP's answer here.
     *
     * Returns NULL — never an empty shape — when the source cannot be located or
     * parsed, so the caller can tell "declares nothing" from "we could not
     * look". Within the shape, `property` is NULL when this source declares no
     * `$casts` default at all, and an ARRAY (possibly empty) when it does: the
     * difference is what stops the walk. `complete` is FALSE when a `$casts`
     * default IS declared but carries no array literal to read
     * (`protected $casts = self::CASTS;`).
     *
     * @return array{property: array<string, string>|null, complete: bool}|null
     */
    private function declaredPropertyCasts(ClassReflection $classReflection): ?array
    {
        $name = $classReflection->getName();

        if (array_key_exists($name, $this->declarationCache)) {
            return $this->declarationCache[$name];
        }

        $this->declarationCache[$name] = null;

        $file = $classReflection->getFileName();

        if ($file === null) {
            return null;
        }

        try {
            $stmts = $this->parser->parseFile($file);
        } catch (ParserErrorsException) {
            return null;
        }

        $classNode = $this->findClassNode($stmts, $name);

        if ($classNode === null) {
            return null;
        }

        $property = null;
        $complete = true;

        foreach ($classNode->stmts as $stmt) {
            if (!$stmt instanceof Property) {
                continue;
            }

            foreach ($stmt->props as $prop) {
                if ($prop->name->toString() !== self::CASTS_MEMBER || $prop->default === null) {
                    continue;
                }

                if (!$prop->default instanceof Expr\Array_) {
                    $property = [];
                    $complete = false;

                    continue;
                }

                $property = $this->stringPairs($prop->default);
            }
        }

        $declaration = ['property' => $property, 'complete' => $complete];
        $this->declarationCache[$name] = $declaration;

        return $declaration;
    }

    /**
     * Locate the class-like declaration for `$fqcn` among parsed statements —
     * a class OR a trait, since Laravel models routinely compose their cast map
     * from traits. The injected parser resolves names, so `namespacedName` is
     * populated and the match is exact rather than by short name.
     *
     * @param array<Node> $nodes
     */
    private function findClassNode(array $nodes, string $fqcn): ?ClassLike
    {
        foreach ($nodes as $node) {
            if ($node instanceof ClassLike && $node->namespacedName?->toString() === $fqcn) {
                return $node;
            }

            $found = $this->findClassNode($this->childNodes($node), $fqcn);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * A node's direct child NODES. Sub-node slots also hold strings, ints,
     * booleans and nulls (`Class_::$flags`, `Identifier::$name`, …), so the
     * slot values are filtered rather than assumed traversable.
     *
     * @return list<Node>
     */
    private function childNodes(Node $node): array
    {
        $children = [];

        foreach ($node->getSubNodeNames() as $subNodeName) {
            $subNode = $node->{$subNodeName};

            foreach (is_array($subNode) ? $subNode : [$subNode] as $candidate) {
                if ($candidate instanceof Node) {
                    $children[] = $candidate;
                }
            }
        }

        return $children;
    }

    /**
     * Walks statements in order, tracking each variable's value, and collects
     * the value of every `return` against the variables as they stand there.
     *
     * A variable stays EXACT only across straight-line `=`, `+=`, `??=`,
     * `$v['key'] = 'cast'` and `unset($v['key'])`. Any other statement naming
     * it — a branch, a loop, a call that may take it by reference — leaves it
     * WILD. `$complete` turns FALSE on a return with no readable source
     * (`return self::CASTS;`); the caller also clears it for a body with no
     * return at all, which is the WR-1462 `CleaningParser`-emptied body.
     *
     * @param array<Node>              $nodes
     * @param array<string, CastValue> $variables
     * @param CastValue                $parent
     * @param list<CastValue>          $returns
     *
     * @return array<string, CastValue>
     */
    private function walkStatements(
        array $nodes,
        array $variables,
        array $parent,
        array &$returns,
        bool &$complete,
        bool &$sawReturn,
    ): array {
        foreach ($nodes as $node) {
            // A nested function-like or anonymous class carries its own returns.
            if ($node instanceof FunctionLike || $node instanceof Class_) {
                continue;
            }

            if ($node instanceof Return_) {
                $sawReturn = true;

                if ($node->expr !== null) {
                    $returns[] = $value = $this->valueOf($node->expr, $variables, $parent);
                    $complete = $complete && $value['sourced'];
                }

                continue;
            }

            // A return sits only in a statement, and the statement already
            // accounts for the variables its expressions name.
            if (!$node instanceof Node\Stmt) {
                continue;
            }

            $assigned = $this->straightLineAssignment($node, $variables, $parent);

            if ($assigned !== null) {
                $variables = [...$variables, ...$assigned];

                continue;
            }

            // Each block starts from the variables on entry: a branch never
            // sees its sibling's writes.
            foreach ($node->getSubNodeNames() as $subNodeName) {
                $block = [];
                $subNode = $node->{$subNodeName};

                foreach (is_array($subNode) ? $subNode : [$subNode] as $candidate) {
                    if ($candidate instanceof Node) {
                        $block[] = $candidate;
                    }
                }

                $this->walkStatements($block, $variables, $parent, $returns, $complete, $sawReturn);
            }

            $spill = $this->opaqueValue($node, $variables, $parent);

            foreach ($this->variableNames($node) as $name) {
                $variables[$name] = $this->alternatives([$variables[$name] ?? self::wildValue(), $spill, self::wildValue()]);
            }
        }

        return $variables;
    }

    /**
     * The variable a straight-line statement assigns and its new value, NULL
     * for a statement the walk must treat as opaque.
     *
     * @param array<string, CastValue> $variables
     * @param CastValue                $parent
     *
     * @return array<string, CastValue>|null
     */
    private function straightLineAssignment(Node $node, array $variables, array $parent): ?array
    {
        if ($node instanceof Unset_ && count($node->vars) === 1) {
            [$name, $key] = $this->dimension($node->vars[0]) ?? ['', ''];
            $held = $variables[$name]['alts'] ?? null;

            if ($held === null) {
                return null;
            }

            $alts = [];

            foreach ($held as $alt) {
                unset($alt[$key]);
                $alts[] = $alt;
            }

            return [$name => $this->exactValue($alts)];
        }

        $assign = $node instanceof Node\Stmt\Expression ? $node->expr : null;

        if (
            !($assign instanceof Expr\Assign || $assign instanceof Expr\AssignOp\Plus || $assign instanceof Expr\AssignOp\Coalesce)
            || !$this->isPlainValue($assign->expr)
        ) {
            return null;
        }

        $dimension = $this->dimension($assign->var);
        $cast = $this->castValue($assign->expr);

        if ($assign->var instanceof Expr\Variable && is_string($assign->var->name)) {
            [$name, $held] = [$assign->var->name, $variables[$assign->var->name] ?? self::wildValue()];
            $assigned = $this->valueOf($assign->expr, $variables, $parent);
        } elseif ($dimension !== null && $cast !== null && !$assign instanceof Expr\AssignOp\Plus) {
            [$name, $held] = [$dimension[0], $variables[$dimension[0]] ?? $this->exactValue([[]])];
            $assigned = $this->mergedValue($held, $this->exactValue([[$dimension[1] => $cast]]));
        } else {
            return null;
        }

        return [$name => match (true) {
            $assign instanceof Expr\AssignOp\Plus => $this->mergedValue($assigned, $held),
            // `??=` may or may not write, so both values are possible.
            $assign instanceof Expr\AssignOp\Coalesce => $this->alternatives([$held, $assigned]),
            default => $assigned,
        }];
    }

    /**
     * `[variable, key]` for `$variable['key']`, NULL for any other node.
     *
     * @return array{string, string}|null
     */
    private function dimension(Node $node): ?array
    {
        return $node instanceof Expr\ArrayDimFetch
            && $node->var instanceof Expr\Variable
            && is_string($node->var->name)
            && $node->dim instanceof String_
            ? [$node->var->name, $node->dim->value]
            : null;
    }

    /**
     * Whether an expression writes no variable: no nested assignment, and no
     * call but `parent::casts()`, `array_merge()` and `array_replace()` — any
     * other call may take an argument by reference.
     */
    private function isPlainValue(Node $node): bool
    {
        if ($node instanceof Expr\Assign || $node instanceof Expr\AssignOp || $node instanceof Expr\AssignRef) {
            return false;
        }

        if ($node instanceof Expr\CallLike && !$this->isParentCastsCall($node) && !$this->isMergeCall($node)) {
            return false;
        }

        foreach ($this->childNodes($node) as $child) {
            if (!$this->isPlainValue($child)) {
                return false;
            }
        }

        return true;
    }

    /**
     * One expression's value, composed in PHP's override order: array items and
     * spreads in source order, `array_merge()` / `array_replace()` arguments in
     * order, `$a + $b` with the LEFT operand winning; `?:`, `??`, a ternary or a
     * `match` as alternatives. Anything else is WILD — see `opaqueValue()`.
     *
     * @param array<string, CastValue> $variables
     * @param CastValue                $parent
     *
     * @return CastValue
     */
    private function valueOf(Expr $expr, array $variables, array $parent): array
    {
        if ($this->isParentCastsCall($expr)) {
            return $parent;
        }

        if ($expr instanceof Expr\Variable && is_string($expr->name) && array_key_exists($expr->name, $variables)) {
            return $variables[$expr->name];
        }

        if ($expr instanceof Expr\Array_) {
            $value = $this->exactValue([[]]);

            foreach ($expr->items as $item) {
                $cast = $this->castValue($item->value);

                if ($item->unpack) {
                    $value = $this->mergedValue($value, $this->valueOf($item->value, $variables, $parent));
                } elseif ($item->key instanceof String_ && $cast !== null) {
                    $value = $this->mergedValue($value, $this->exactValue([[$item->key->value => $cast]]));
                }
            }

            return $value;
        }

        if ($expr instanceof Expr\FuncCall && $this->isMergeCall($expr)) {
            $value = $this->exactValue([[]]);

            foreach ($expr->getArgs() as $arg) {
                $value = $this->mergedValue($value, $arg->unpack ? self::wildValue() : $this->valueOf($arg->value, $variables, $parent));
            }

            return $value;
        }

        if ($expr instanceof Expr\BinaryOp\Plus) {
            return $this->mergedValue($this->valueOf($expr->right, $variables, $parent), $this->valueOf($expr->left, $variables, $parent));
        }

        $branches = match (true) {
            $expr instanceof Expr\Ternary => [$expr->if ?? $expr->cond, $expr->else],
            $expr instanceof Expr\BinaryOp\Coalesce => [$expr->left, $expr->right],
            $expr instanceof Expr\Match_ => array_map(static fn(Node\MatchArm $arm): Expr => $arm->body, $expr->arms),
            default => [],
        };

        if ($branches !== []) {
            return $this->alternatives(array_values(array_map(fn(Expr $branch): array => $this->valueOf($branch, $variables, $parent), $branches)));
        }

        return $this->opaqueValue($expr, $variables, $parent);
    }

    /**
     * `array_merge()` or `array_replace()`, which agree on string keys.
     */
    private function isMergeCall(Node $node): bool
    {
        return $node instanceof Expr\FuncCall
            && $node->name instanceof Node\Name
            && in_array($node->name->toLowerString(), ['array_merge', 'array_replace'], true);
    }

    /**
     * WILD — fail closed — for what the rule cannot evaluate: every cast its
     * array literals, a captured `parent::casts()` or the variables it names
     * could carry. A bare `self::CASTS` carries none and is not SOURCED.
     *
     * @param array<string, CastValue> $variables
     * @param CastValue                $parent
     *
     * @return CastValue
     */
    private function opaqueValue(Node $node, array $variables, array $parent): array
    {
        $parts = [self::wildValue()];
        $literals = [];

        $this->collectArrayLiterals([$node], $literals);

        foreach ($literals as $literal) {
            $parts[] = $this->valueOf($literal, $variables, $parent);
        }

        if ($this->capturesParentCastsCall($node)) {
            $parts[] = $parent;
        }

        foreach ($this->variableNames($node) as $name) {
            if (array_key_exists($name, $variables)) {
                $parts[] = $variables[$name];
            }
        }

        return $this->alternatives($parts);
    }

    /**
     * Every variable a node names but `$this`, outside nested function-likes.
     *
     * @return list<string>
     */
    private function variableNames(Node $node): array
    {
        if ($node instanceof FunctionLike || $node instanceof Class_) {
            return [];
        }

        $names = $node instanceof Expr\Variable && is_string($node->name) && $node->name !== 'this' ? [$node->name] : [];

        foreach ($this->childNodes($node) as $child) {
            $names = [...$names, ...$this->variableNames($child)];
        }

        return $names;
    }

    /**
     * `array_merge($lower, $upper)`. An exact upper overwrites its own keys even
     * over a WILD lower; under a WILD upper a credential from either side wins.
     *
     * @param CastValue $lower
     * @param CastValue $upper
     *
     * @return CastValue
     */
    private function mergedValue(array $lower, array $upper): array
    {
        if ($upper['alts'] === null) {
            return $this->wildOf($this->unionPreferringCredentials($lower['union'], $upper['union']), $lower['sourced'] || $upper['sourced']);
        }

        $alts = [];

        foreach ($lower['alts'] ?? [$lower['union']] as $below) {
            foreach ($upper['alts'] as $above) {
                $alts[] = array_merge($below, $above);
            }
        }

        return $lower['alts'] === null
            ? $this->wildOf($this->exactValue($alts)['union'], true)
            : $this->exactValue($alts);
    }

    /**
     * Possible values as one: exact while all are, else WILD with every
     * credential cast any of them carries.
     *
     * @param list<CastValue> $values
     *
     * @return CastValue
     */
    private function alternatives(array $values): array
    {
        if ($values === []) {
            return $this->exactValue([[]]);
        }

        $alts = [];
        $union = [];
        $sourced = false;

        foreach ($values as $value) {
            $alts = $alts === null || $value['alts'] === null ? null : [...$alts, ...$value['alts']];
            $union = $this->unionPreferringCredentials($union, $value['union']);
            $sourced = $sourced || $value['sourced'];
        }

        return $alts === null ? $this->wildOf($union, $sourced) : $this->exactValue($alts);
    }

    /**
     * The maps PHP may return, enumerated; past `MAX_ALTERNATIVES` WILD instead
     * of truncated.
     *
     * @param list<array<string, string>> $alts
     *
     * @return CastValue
     */
    private function exactValue(array $alts): array
    {
        $union = [];

        foreach ($alts as $alt) {
            $union = $this->unionPreferringCredentials($union, $alt);
        }

        return count($alts) > self::MAX_ALTERNATIVES
            ? $this->wildOf($union, true)
            : ['alts' => $alts, 'union' => $union, 'sourced' => true];
    }

    /**
     * @param array<string, string> $union
     *
     * @return CastValue
     */
    private function wildOf(array $union, bool $sourced): array
    {
        return ['alts' => null, 'union' => $union, 'sourced' => $sourced];
    }

    /**
     * @return CastValue
     */
    private static function wildValue(): array
    {
        return ['alts' => null, 'union' => [], 'sourced' => false];
    }

    /**
     * Array literals reachable inside one expression WITHOUT descending into a
     * collected array — so `['a' => ['b' => 'c']]` contributes the outer array
     * only, and `'b' => 'c'` never becomes a cast pair of its own. Composition
     * expressions DO contribute: `array_merge(parent::casts(), [...])` and a
     * ternary over two literals both yield the literals they carry.
     *
     * A literal inside a function-like (a closure or arrow function passed as an
     * argument, an anonymous class) is NOT collected — it is a callback's return
     * value, not this cast map, and harvesting it would be a false positive on a
     * column the model never casts.
     *
     * @param list<Node>        $nodes
     * @param list<Expr\Array_> $arrays
     */
    private function collectArrayLiterals(array $nodes, array &$arrays): void
    {
        foreach ($nodes as $node) {
            if ($node instanceof FunctionLike || $node instanceof Class_) {
                continue;
            }

            if ($node instanceof Expr\Array_) {
                $arrays[] = $node;

                continue;
            }

            $this->collectArrayLiterals($this->childNodes($node), $arrays);
        }
    }

    /**
     * `'key' => 'value'` pairs of an array literal, a `Cast::class` value read
     * as the class name. Non-string keys and computed values are skipped — see
     * the class docblock's out-of-scope list.
     *
     * A class cast is kept rather than skipped because it REPLACES whatever an
     * earlier declaration said about the same column: skipping it let a
     * `$casts` string cast survive a `casts()` class cast that overrides it at
     * runtime (the `PropertyThenClassCastMethod` shape).
     *
     * @return array<string, string>
     */
    private function stringPairs(Expr $expr): array
    {
        if (!$expr instanceof Expr\Array_) {
            return [];
        }

        $pairs = [];

        foreach ($expr->items as $item) {
            $cast = $this->castValue($item->value);

            if ($item->key instanceof String_ && $cast !== null) {
                $pairs[$item->key->value] = $cast;
            }
        }

        return $pairs;
    }

    /**
     * A cast value read from source: a string literal, or a `Cast::class`
     * constant read as the class name. Anything computed is NULL.
     */
    private function castValue(Expr $value): ?string
    {
        if ($value instanceof String_) {
            return $value->value;
        }

        if (
            $value instanceof Expr\ClassConstFetch
            && $value->class instanceof Node\Name
            && $value->name instanceof Identifier
            && $value->name->toLowerString() === 'class'
        ) {
            return $value->class->toString();
        }

        return null;
    }

    /**
     * @param list<string> $unreadable
     */
    private function buildUnreadableSourceError(
        MethodCall $node,
        string $modelFqcn,
        array $unreadable,
    ): IdentifierRuleError {
        $message = sprintf(
            'Cannot verify this write against %s: the PHP declaring %s could not be located or parsed, so the credential-cast map is incomplete and a hashed/encrypted column in this payload would go unreported. Fix the source, or suppress %s here if the write is known safe.',
            $modelFqcn,
            implode(', ', $unreadable),
            self::UNREADABLE_IDENTIFIER,
        );

        return RuleErrorBuilder::message($message)
            ->identifier(self::UNREADABLE_IDENTIFIER)
            ->line($node->getStartLine())
            ->build();
    }

    /**
     * @param list<string> $incomplete
     */
    private function buildIncompleteCastMapError(
        MethodCall $node,
        string $modelFqcn,
        array $incomplete,
    ): IdentifierRuleError {
        $message = sprintf(
            'Cannot verify this write against %s: %s declares casts in a form this rule cannot read (a casts() return or a $casts default carrying no array literal, such as a class constant or a helper call), so the credential-cast map is incomplete and a hashed/encrypted column in this payload would go unreported. Restate the credential columns as literal string pairs, or suppress %s here if the write is known safe.',
            $modelFqcn,
            implode(', ', $incomplete),
            self::INCOMPLETE_IDENTIFIER,
        );

        return RuleErrorBuilder::message($message)
            ->identifier(self::INCOMPLETE_IDENTIFIER)
            ->line($node->getStartLine())
            ->build();
    }

    private function buildConfiguredModelMissingError(MethodCall $node, string $modelFqcn): IdentifierRuleError
    {
        $message = sprintf(
            'Cannot verify this write: credentialCastTableModels maps this table to %s, which does not exist, so no credential-cast map could be read and a hashed/encrypted column in this payload would go unreported. Fix the FQCN in the parameter, or remove the mapping if the table is no longer covered.',
            $modelFqcn,
        );

        return RuleErrorBuilder::message($message)
            ->identifier(self::CONFIG_IDENTIFIER)
            ->line($node->getStartLine())
            ->build();
    }

    private function buildError(
        MethodCall $node,
        string $modelFqcn,
        string $column,
        string $cast,
        string $method,
    ): IdentifierRuleError {
        $message = sprintf(
            "Attribute '%s' on %s carries the '%s' cast, but %s() is a query-builder write that bypasses the cast and stores the raw value. Write it through the model path instead (assign the attribute and save the model).",
            $column,
            $modelFqcn,
            $cast,
            $method,
        );

        return RuleErrorBuilder::message($message)
            ->identifier(self::IDENTIFIER)
            ->line($node->getStartLine())
            ->build();
    }
}
