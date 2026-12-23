<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use DateTimeInterface;
use Illuminate\Support\Facades\Date;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Constant\ConstantArrayType;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;
use ScriptDevelopment\PhpstanWarroomRules\Support\NamespacePrefix;

use function array_filter;
use function array_key_exists;
use function array_unique;
use function array_values;
use function count;
use function implode;
use function in_array;
use function mb_strrpos;
use function mb_strtolower;
use function mb_substr;
use function min;
use function sprintf;

/**
 * Forbids constructing a date/time value from a STRING anywhere outside the
 * namespaces where the boundary decode is allowed to live.
 *
 * Doctrine source: ADR-0020 Amendment 1 (Semantic Boundary Types) — "decoding
 * happens once, at the boundary"; ADR-0031 (instant vs wall-clock) supplies the
 * semantics the boundary type is obliged to carry.
 *
 * The failure this closes is not a parse that throws. It is a parse that
 * SUCCEEDS in fifty places with fifty slightly different readings of the same
 * string: a month-only bound, a `24:00` end-of-day, a bare `T` separator, an
 * IANA zone the next Action drops, a day treated as an instant. Every one of
 * those is a local, defensible decision, and the disagreement only becomes
 * visible in a report that does not balance.
 *
 * WHAT FIRES (three call shapes, `getNodeType()` returns `CallLike` so one
 * registration sees all of them — mirrors `EnforceCurrentUserAttributeRule`):
 *
 *   1. `StaticCall` whose class RESOLVES to a `DateTimeInterface` subtype
 *      (`Carbon\Carbon`, `Carbon\CarbonImmutable`, `Illuminate\Support\Carbon`,
 *      `\DateTime`, `\DateTimeImmutable`, and any subclass) or to the
 *      `Illuminate\Support\Facades\Date` facade, with a method name in
 *      `PARSING_METHODS`.
 *   2. `New_` of a `DateTimeInterface` subtype.
 *   3. `FuncCall` whose callee RESOLVES to one of `PARSING_FUNCTIONS`.
 *      Resolution is through the `ReflectionProvider`, never the written
 *      token: PHP resolves an unqualified call to a same-namespace
 *      declaration when one exists, so `App\Support\strtotime()` is not the
 *      global function and must not fire. A `FuncCall` whose name is an `Expr`
 *      (a variable function) has no resolvable callee and stays out of scope.
 *
 * — each of them ONLY when the argument in the call's DECODED SLOT is present
 * and its type is not provably non-string (`decodedSlotMayBeAString()`). The
 * slot is named per verb, not assumed to be argument zero: `createFromFormat`
 * decodes its `$time`, the SECOND parameter, and `create` decodes its `$year`.
 * It is addressed by parameter NAME first and by position second, because a
 * named argument does not sit at its parameter's index:
 * `create(timezone: 'Europe/Amsterdam')` hands the call no date input at all,
 * and `create(month: 1, year: $raw)` hands it a string at index 1. That one
 * gate is what separates a decode from everything else the same names can do:
 * `Carbon::create(2026, 9, 7)` assembles a date from integers,
 * `Carbon::make($carbon)` re-wraps a value already decoded, `Carbon::create()`
 * and `date_create()` read the clock, `new CarbonImmutable(null, $tz)` is "now
 * in a zone" — none of them interprets a string, and none of them fires. The
 * gate's DIRECTION is deliberate: `mixed`, `int|string` and `?string` DO fire,
 * because an untyped value at a parse site (`$request->input('from')`) is
 * exactly the input the boundary type exists to pin down; a gate that demanded
 * a PROVEN string would exempt every one of those.
 *
 * `Carbon\CarbonInterface` extends `DateTimeInterface`, so ONE supertype check
 * covers the Carbon family and the two PHP natives. A second, Carbon-specific
 * check could never be proved to work: no input tells the two apart. A Carbon
 * release that stopped extending `DateTimeInterface` would narrow this rule to
 * the natives, so `testCarbonInterfaceExtendsTheDateTimeAnchor` asserts it.
 *
 * WHAT DOES NOT FIRE, by design — none of these decodes a string:
 *   - `now()`, `today()`, `yesterday()`, `tomorrow()`, `instance()`,
 *     `fromSerialized()` and the `createFromTimestamp*` family. A timestamp is
 *     already an instant; there is nothing to interpret. Each of these is named
 *     in `NON_DECODING_FACTORIES` with its reason, so a factory belonging to
 *     neither constant is a failed test rather than a silent escape.
 *   - `createFromTime()`, `createStrict()` and `createSafe()`. They are
 *     component factories like `create()`, but no string can reach the parse
 *     branch through any of them: `create()` parses `$year` alone and
 *     `createFromTime()` fills `$hour`, `createStrict()` declares `?int`
 *     components, and `createSafe()` rejects every component that is not an
 *     `int` before it calls `create()`. They are on `NON_DECODING_FACTORIES`,
 *     and the allowlist gate proves the claim by CALLING them.
 *   - An unpacked argument whose element at the slot cannot be read at all —
 *     a `Traversable` spread, or one the slot sits behind. Neither an order nor
 *     a length is available, so the rule declines rather than guessing, the
 *     same call it makes on a dynamic class expression. Accepted false
 *     negative, pinned by fixture.
 *   - Any listed call whose decoded slot is absent or provably not a string
 *     (see the gate above): zero-argument construction and factories, integer
 *     components, `null`, an existing `DateTimeInterface` value.
 *   - Instance calls: `$date->format(...)`, `$date->addDays(1)`,
 *     `$date->startOfDay()`. The value object is already decoded; moving it
 *     around is what the boundary type exists FOR.
 *   - A `StaticCall` on a dynamic class expression (`$class::parse(...)`), and
 *     a `New_` on a dynamic class expression. An accepted false negative: the
 *     receiver has no resolvable name, and guessing one would be a
 *     false-positive source a boundary rule cannot afford.
 *   - A first-class callable (`Carbon::parse(...)`). Nothing is decoded at
 *     that site, and PHPStan does not hand the node to this rule. Accepted
 *     false negative, pinned by fixture.
 *   - A local class that merely happens to be NAMED `Carbon` and declares a
 *     static `parse()`. Resolution is by TYPE, never by string-matching the
 *     class name — pinned by a negative fixture.
 *
 * THE ALLOWED NAMESPACES ARE CONFIGURATION, not a hardcoded carve-out. A class
 * whose namespace EQUALS an entry in `dateParsingNamespaces`, or continues one
 * across a namespace SEPARATOR, is silent — so `App\Casts\Money` is inside
 * `App\Casts` and `App\CastsReport` is not. The default
 * `['App\Support\Time', 'App\Support\DateTime', 'App\Casts']` covers the two
 * boundary doors ADR-0020 Amd 1 names: a dedicated decode helper (emmie ships
 * `App\Support\DateTime\InstantParser`; lokalekeuze's lands under
 * `App\Support\Time`) and the row-to-model cast (`App\Casts`), where the string
 * genuinely arrives from outside and must become a value object exactly once. A
 * territory narrows or widens by configuration; the rule itself knows nothing
 * about any territory's layout.
 *
 * A class in the GLOBAL namespace (`$scope->getNamespace() === null`) is
 * outside every configured prefix and therefore fires. That is deliberate:
 * consumers analyse `app/`, which is namespaced throughout, and a
 * global-namespace parse is by definition not inside a boundary namespace.
 *
 * @implements Rule<CallLike>
 */
final class ForbidAdHocDateParsingRule implements Rule
{
    /**
     * The other half of Carbon's static factory surface: methods that return an
     * instance without interpreting any argument as a date/time string. Listing
     * them is what lets `testEveryCarbonStaticFactoryIsClassifiedAsDecodingOrNot`
     * fail on a factory that is in NEITHER constant.
     *
     * The reason is not decoration — it is the claim the entry makes, and
     * `testNoAllowedFactoryCanDecodeAStringInADecodedSlot` checks it. Where a
     * signature cannot admit a string in a decoded slot the signature settles
     * it; where it can, the test CALLS the factory with a date string and
     * requires the result not to be the instant `parse()` reads from it. That
     * is what stops a future author silencing a decoder by moving its name
     * down here, and it is why `createSafe`'s untyped `$year` is safe to
     * allowlist while `parse`'s `string $time` is not.
     *
     * Analysis never reads it: a name that is absent from `PARSING_METHODS`
     * already returns no error, so consulting this list at analysis time would
     * be a branch no input could distinguish. Its only reader is the
     * completeness test, and `public` is what says so — a private constant
     * nothing in this class consults is `classConstant.unused`, and the fix for
     * that is to declare the external reader, not to invent a use.
     *
     * @var array<string, string>
     */
    public const array NON_DECODING_FACTORIES = [
        'now' => 'Reads the clock. There is no argument to interpret.',
        'today' => 'Reads the clock, truncated to the day.',
        'tomorrow' => 'Reads the clock, offset by a day.',
        'yesterday' => 'Reads the clock, offset by a day.',
        'instance' => 'Re-wraps a DateTimeInterface that is already decoded.',
        'createfrominterface' => 'Re-wraps a DateTimeInterface that is already decoded.',
        'createfromimmutable' => 'Re-wraps a DateTimeImmutable that is already decoded.',
        'createfrommutable' => 'Re-wraps a DateTime that is already decoded.',
        'createfromid' => 'Reads the embedded timestamp of an ordered UUID or ULID, not a date string.',
        'fromserialized' => 'Restores a previously serialized instance.',
        '__set_state' => 'Restores an instance from its var_export() form.',
        'createfromtimestamp' => 'A timestamp is already an instant; nothing is interpreted.',
        'createfromtimestamputc' => 'A timestamp is already an instant; nothing is interpreted.',
        'createfromtimestampms' => 'A timestamp is already an instant; nothing is interpreted.',
        'createfromtimestampmsutc' => 'A timestamp is already an instant; nothing is interpreted.',
        'startoftime' => 'The lowest representable instant. It takes no argument.',
        'endoftime' => 'The highest representable instant. It takes no argument.',
        'gettestnow' => 'Returns the configured test clock; it is a getter, not a factory over an argument.',
        'createfromtime' => 'Assembles a time from components. It delegates to create() with a null $year, and $year is the only slot create() ever parses; a $hour reaches sprintf() as a component.',
        'createstrict' => 'Declares ?int components, so no string reaches create() as $year and its parse branch cannot be taken.',
        'createsafe' => 'Rejects every component that is not an int before it calls create(), so a string never reaches the parse branch.',
    ];

    private const string IDENTIFIER = 'forbidAdHocDateParsing.stringParsedOutsideBoundary';

    /**
     * The supertype every date/time class this rule cares about shares.
     * `Carbon\CarbonInterface` extends it, so does `\DateTime` and
     * `\DateTimeImmutable`, and userland cannot implement it directly — which
     * makes it an exact fit for "is this a date/time class" with no ancestry
     * list to maintain.
     */
    private const string DATE_TIME_ANCHOR = DateTimeInterface::class;

    private const string DATE_FACADE = Date::class;

    /**
     * Static factory methods that interpret a STRING, mapped to the SLOT that
     * carries it — the accepted parameter spellings and the position. The names
     * alone do not discriminate: `create`, `createFromDate` and
     * `createMidnightDate` also accept integer components, `make` and `parse`
     * also re-wrap an existing value, and every one of them is a clock read
     * with no argument at all. What earns those three a place here is the ONE
     * mechanism: they put the string in `$year`, and Carbon's `create()`
     * delegates to `parse()` exactly when its `$year` is a non-numeric string.
     * The gate in `decodedSlotMayBeAString()` is what turns a name here into a
     * finding, so the list stays wide and the gate stays narrow. The same
     * mechanism keeps `createFromTime`, `createStrict` and `createSafe` off it
     * (see the class docblock).
     *
     * The slot is NOT argument zero for the `*FromFormat` family: the format
     * string sits there and the decoded value is the `$time` after it, two
     * places along for the locale-aware pair. `createFromFormat` carries two
     * spellings because Carbon names that parameter `$time` and the two PHP
     * natives name it `$datetime`; every slot here is pinned against the real
     * signatures in `testEveryDecodedSlotMatchesTheParameterItNames`.
     *
     * What keeps the list COMPLETE is a test, not care:
     * `testEveryCarbonStaticFactoryIsClassifiedAsDecodingOrNot` reflects
     * Carbon's real static surface and fails on any factory that is neither a
     * key here nor a key of `NON_DECODING_FACTORIES`. By hand, three were
     * missed.
     *
     * Keys are lower-case because PHP dispatches a static method
     * case-insensitively and the lookup folds the written identifier to match.
     *
     * @var array<string, array{0: list<string>, 1: int}>
     */
    private const array PARSING_METHODS = [
        'parse' => [['time'], 0],
        'rawparse' => [['time'], 0],
        'parsefromlocale' => [['time'], 0],
        'createfromformat' => [['time', 'datetime'], 1],
        'rawcreatefromformat' => [['time'], 1],
        'createfromisoformat' => [['time'], 1],
        'createfromlocaleformat' => [['time'], 2],
        'createfromlocaleisoformat' => [['time'], 2],
        'createfromtimestring' => [['time'], 0],
        'createfromdate' => [['year'], 0],
        'createmidnightdate' => [['year'], 0],
        'create' => [['year'], 0],
        'make' => [['var'], 0],
    ];

    /**
     * The slot `new DateTimeImmutable(...)` / `new CarbonImmutable(...)`
     * decodes. Carbon spells that constructor parameter `$time`, the two PHP
     * natives spell it `$datetime`, and `new CarbonImmutable(timezone: $tz)` is
     * "now in a zone" with nothing in the slot at all.
     *
     * @var array{0: list<string>, 1: int}
     */
    private const array CONSTRUCTOR_SLOT = [['time', 'datetime'], 0];

    /**
     * Procedural equivalents of the same decode, mapped to the same kind of
     * slot. The `*_from_format` aliases of `createFromFormat` are here because
     * without them that decode is one token away from silence. Every one of
     * these spells its decoded parameter `$datetime`; the three `*_from_format`
     * shapes carry it after the format, at index 1.
     *
     * @var array<string, array{0: list<string>, 1: int}>
     */
    private const array PARSING_FUNCTIONS = [
        'strtotime' => [['datetime'], 0],
        'date_create' => [['datetime'], 0],
        'date_create_immutable' => [['datetime'], 0],
        'date_create_from_format' => [['datetime'], 1],
        'date_create_immutable_from_format' => [['datetime'], 1],
        'date_parse' => [['datetime'], 0],
        'date_parse_from_format' => [['datetime'], 1],
    ];

    /** @var list<string> */
    private array $dateParsingNamespaces;

    /**
     * @param list<string> $dateParsingNamespaces namespace prefixes inside
     *                                            which a date/time string may
     *                                            be decoded
     */
    public function __construct(
        private ReflectionProvider $reflectionProvider,
        array $dateParsingNamespaces = ['App\Support\Time', 'App\Support\DateTime', 'App\Casts'],
    ) {
        $this->dateParsingNamespaces = NamespacePrefix::normalise($dateParsingNamespaces);
    }

    public function getNodeType(): string
    {
        return CallLike::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($this->insideBoundaryNamespace($scope)) {
            return [];
        }

        if ($node instanceof StaticCall) {
            return $this->processStaticCall($node, $scope);
        }

        if ($node instanceof New_) {
            return $this->processNew($node, $scope);
        }

        if ($node instanceof FuncCall) {
            return $this->processFuncCall($node, $scope);
        }

        return [];
    }

    private function insideBoundaryNamespace(Scope $scope): bool
    {
        $namespace = $scope->getNamespace();

        return $namespace !== null && NamespacePrefix::containsAny($this->dateParsingNamespaces, $namespace);
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function processStaticCall(StaticCall $node, Scope $scope): array
    {
        if (!$node->name instanceof Identifier) {
            return [];
        }

        $method = $node->name->toString();

        // PHP dispatches `PARSE()` and `parse()` to the same method, so the
        // written identifier is folded before the lookup. It is still what the
        // error reports — that is the token the reader has to go and change.
        $folded = mb_strtolower($method);

        if (!array_key_exists($folded, self::PARSING_METHODS)) {
            return [];
        }

        [$names, $position] = self::PARSING_METHODS[$folded];

        if (!$this->decodedSlotMayBeAString($node, $scope, $names, $position)) {
            return [];
        }

        $class = $this->resolveClassName($node->class, $scope);

        if ($class === null) {
            return [];
        }

        if ($class !== self::DATE_FACADE && !$this->isDateTimeClass($class)) {
            return [];
        }

        return [$this->buildError(sprintf('%s::%s()', $this->shortName($class), $method))];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function processNew(New_ $node, Scope $scope): array
    {
        [$names, $position] = self::CONSTRUCTOR_SLOT;

        if (!$this->decodedSlotMayBeAString($node, $scope, $names, $position)) {
            return [];
        }

        $class = $this->resolveClassName($node->class, $scope);

        if ($class === null || !$this->isDateTimeClass($class)) {
            return [];
        }

        return [$this->buildError(sprintf('new %s()', $this->shortName($class)))];
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function processFuncCall(FuncCall $node, Scope $scope): array
    {
        if (!$node->name instanceof Name) {
            return [];
        }

        // The callee is RESOLVED, never read off the token. An unqualified
        // call inside a namespace resolves to a same-namespace declaration
        // when one exists, so a local `strtotime()` helper is not the global
        // function and must not fire; `use function strtotime as decode;`
        // is the same question from the other side.
        if (!$this->reflectionProvider->hasFunction($node->name, $scope)) {
            return [];
        }

        $function = mb_strtolower($this->reflectionProvider->getFunction($node->name, $scope)->getName());

        if (!array_key_exists($function, self::PARSING_FUNCTIONS)) {
            return [];
        }

        [$names, $position] = self::PARSING_FUNCTIONS[$function];

        if (!$this->decodedSlotMayBeAString($node, $scope, $names, $position)) {
            return [];
        }

        return [$this->buildError(sprintf('%s()', $function))];
    }

    /**
     * The argument gate shared by all three shapes: a call decodes only if the
     * argument in its decoded slot is present and the analyser cannot prove it
     * is NOT a string. Absent argument, integer components, `null` and an
     * existing value object all resolve `isString()` to "no" and are silent;
     * `string`, `mixed`, `int|string` and `?string` are not provably
     * non-string and fire.
     *
     * `getArgs()` is safe to call unguarded even though it asserts
     * `!isFirstClassCallable()`: PHPStan substitutes `StaticMethodCallableNode`
     * / `FunctionCallableNode` / `MethodCallableNode` for a first-class
     * callable, and none of those extends `CallLike`, so this rule's
     * registration cannot receive one. A guard here would be unreachable code
     * no test could pin and every mutation of it would escape. The upstream
     * substitution is asserted in the rule test instead.
     *
     * @param list<string> $names
     */
    private function decodedSlotMayBeAString(CallLike $node, Scope $scope, array $names, int $position): bool
    {
        $type = $this->decodedSlotType($node, $scope, $names, $position);

        return $type !== null && !$type->isString()->no();
    }

    /**
     * The TYPE that reaches the decoded slot, addressed by NAME first and by
     * position second. Null means no argument reaches the slot at all.
     *
     * A TYPE rather than an `Arg`, because an unpacked argument breaks the
     * one-argument-one-parameter correspondence the AST otherwise has. Spread
     * an array into a call and php-parser carries ONE `Arg` whose value is the
     * whole ARRAY, however many parameters it fills — so reading that `Arg`'s
     * type asks "is this array a string", the analyser answers a confident no,
     * and `Carbon::parse(...$raw)` decodes a string in silence. The slot's type
     * has to come from INSIDE the unpacked array, at the offset the slot
     * actually lands on. `ForbidCredentialCastBypassRule::argumentAt()` returns
     * an `Arg` and carries that blind spot on a payload spread; WR-1307 holds it,
     * with whether both rules should read PHPStan's resolved parameter binding
     * instead of mapping arguments by hand.
     *
     * @param list<string> $names accepted spellings of the parameter, because
     *                            Carbon and the two PHP natives disagree on
     *                            `$time` versus `$datetime`
     */
    private function decodedSlotType(CallLike $node, Scope $scope, array $names, int $position): ?Type
    {
        $args = $node->getArgs();

        // Name pass. A string-keyed array spread IS a named-argument spread —
        // `parse(...['time' => $raw])` names the slot exactly as
        // `parse(time: $raw)` does — so the key is asked of the unpacked array
        // here rather than left to the positional pass, which counts integer
        // offsets and would never see it.
        foreach ($args as $argument) {
            if ($argument->name instanceof Identifier && in_array($argument->name->toString(), $names, true)) {
                return $scope->getType($argument->value);
            }

            if (!$argument->unpack) {
                continue;
            }

            $unpacked = $scope->getType($argument->value);

            foreach ($names as $name) {
                $key = new ConstantStringType($name);

                if (!$unpacked->hasOffsetValueType($key)->no()) {
                    return $unpacked->getOffsetValueType($key);
                }
            }
        }

        // Positional pass. PHP requires every positional argument before the
        // first named one, so positional slots are contiguous from zero — but
        // an unpacked array fills as many of them as it has elements, so the
        // index is counted rather than read off the argument list. Counting
        // rather than refusing whenever ANY argument is named or unpacked keeps
        // `parse($raw, timezone: 'UTC')` covered.
        //
        // PHP numbers an unpacked array's elements from where the unpack
        // starts, in their order, whatever their integer keys: `parse(...[1 =>
        // $raw])` decodes `$raw`. So the pass keeps every position an argument
        // can start at, and an array whose length varies moves the next one to
        // each position it can land on. Every value that can reach the slot is
        // a candidate.
        $starts = [0];
        $openFrom = null;
        $candidates = [];

        foreach ($args as $argument) {
            if ($argument->name !== null) {
                // The guard is what stops a named argument being counted as a
                // positional slot: `create(timezone: 'Europe/Amsterdam')` would
                // otherwise answer index 0 with a string that is not a date
                // input at all. `continue` and `break` are the same statement
                // here — PHP's parser rejects both a positional argument and an
                // unpack after a named one, so nothing following this can fill
                // a positional slot — which is why a mutation between them
                // survives and cannot be killed by any input.
                continue;
            }

            $type = $scope->getType($argument->value);

            if (!$argument->unpack) {
                if ($starts === [$position]) {
                    return $type;
                }

                $starts = [$starts[0] + 1];

                continue;
            }

            // A Traversable has neither an order the analyser knows nor a
            // length, so nothing can be said about which value lands where:
            // the read stops, as it does on a dynamic class expression.
            if ($type->isArray()->no()) {
                break;
            }

            $arrays = $type->isConstantArray()->yes() ? $type->getConstantArrays() : [];

            // An array with no known shape fills an unknown number of slots
            // with values of its value type: `mixed` for an untyped bag, which
            // FIRES, because an unpacked `$request->input()` bag is exactly
            // the input the boundary type exists to pin down.
            if ($arrays === []) {
                $reach = $openFrom === null ? $starts : [...$starts, $openFrom];
                $starts = [];
                $openFrom = $reach === [] ? null : min($reach);

                if ($openFrom !== null) {
                    $candidates[] = $type->getIterableValueType();
                }

                continue;
            }

            $nextStarts = [];
            $nextOpenFrom = null;

            foreach ($arrays as $array) {
                foreach ($array->getAllArrays() as $shape) {
                    $values = self::positionalValues($shape);
                    $at = static fn(int $i): Type => $shape->isKeyOrderKnown() ? $values[$i] : TypeCombinator::union(...$values);
                    $extra = self::unsealedPositionalValue($shape);
                    $ends = $openFrom === null ? [] : [$openFrom + count($values)];

                    foreach ($starts as $start) {
                        if ($position - $start < count($values)) {
                            $candidates[] = $at($position - $start);
                        } elseif ($extra !== null) {
                            $candidates[] = $extra;
                        }

                        if ($extra === null) {
                            $nextStarts[] = $start + count($values);
                        } else {
                            $ends[] = $start + count($values);
                        }
                    }

                    if ($openFrom !== null) {
                        foreach ($values as $i => $value) {
                            if ($openFrom + $i <= $position) {
                                $candidates[] = $at($i);
                            }
                        }

                        if ($extra !== null && $openFrom + count($values) <= $position) {
                            $candidates[] = $extra;
                        }
                    }

                    if ($ends !== []) {
                        $nextOpenFrom = min([...($nextOpenFrom === null ? [] : [$nextOpenFrom]), ...$ends]);
                    }
                }
            }

            $starts = array_values(array_unique(array_filter($nextStarts, static fn(int $start): bool => $start <= $position)));
            $openFrom = $nextOpenFrom !== null && $nextOpenFrom <= $position ? $nextOpenFrom : null;
        }

        return $candidates === [] ? null : TypeCombinator::union(...$candidates);
    }

    /**
     * The value type of an unsealed shape's extra elements, which PHP passes
     * after its listed ones, or null when it has none.
     */
    private static function unsealedPositionalValue(ConstantArrayType $shape): ?Type
    {
        $unsealed = $shape->isUnsealed()->yes() ? $shape->getUnsealedTypes() : null;

        return $unsealed === null ? null : $unsealed[1];
    }

    /**
     * The values an unpacked shape passes by position, in its key order.
     *
     * @return list<Type>
     */
    private static function positionalValues(ConstantArrayType $shape): array
    {
        $values = [];

        foreach ($shape->getKeyTypes() as $i => $key) {
            if ($key->isInteger()->yes()) {
                $values[] = $shape->getValueTypes()[$i];
            }
        }

        return $values;
    }

    /**
     * Resolves a class-position node to an FQCN through the SCOPE, so an
     * aliased import (`use Carbon\CarbonImmutable as C;`) resolves to the real
     * class and a dynamic expression resolves to nothing.
     */
    private function resolveClassName(Node $class, Scope $scope): ?string
    {
        if (!$class instanceof Name) {
            return null;
        }

        return $scope->resolveName($class);
    }

    private function isDateTimeClass(string $class): bool
    {
        return (new ObjectType(self::DATE_TIME_ANCHOR))->isSuperTypeOf(new ObjectType($class))->yes();
    }

    private function shortName(string $class): string
    {
        $position = mb_strrpos($class, '\\');

        return $position === false ? $class : mb_substr($class, $position + 1);
    }

    private function buildError(string $call): IdentifierRuleError
    {
        return RuleErrorBuilder::message(sprintf(
            'Ad-hoc date parsing (%s) outside %s: decode the string once at the boundary and pass the value object (ADR-0020 Amd 1).',
            $call,
            implode(', ', $this->dateParsingNamespaces),
        ))
            ->identifier(self::IDENTIFIER)
            ->build();
    }
}
