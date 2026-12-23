<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Rules;

use PhpParser\Node;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use ScriptDevelopment\PhpstanWarroomRules\Collectors\CacheKeyTaintCollector;

use function array_any;
use function array_fill_keys;
use function array_key_exists;
use function array_keys;
use function array_reverse;
use function array_slice;
use function basename;
use function count;
use function explode;
use function implode;
use function in_array;
use function is_array;
use function ksort;
use function mb_substr;
use function sort;
use function sprintf;
use function str_starts_with;

/**
 * Forbids a cache key derived from an Eloquent attribute whose cast encrypts it
 * — `encrypted`, any `encrypted:*` form, `AsEncryptedArrayObject`,
 * `AsEncryptedCollection` — whether the attribute reaches the key raw,
 * concatenated, interpolated, hashed, or carried inside a value object built in
 * another class.
 *
 * Doctrine source: war-room §Architectural Principles #10 (cache keys must be
 * rotation-invariant when derived from rotatable credentials); ISO 27001
 * A.5.33 on the compliance territories. War-room enforcement queue #24.
 *
 * A key built from a credential puts the credential, or a digest standing in
 * for it, into a second durable store, and every entry keyed by the old
 * credential outlives a rotation. Hashing does not make it compliant: the
 * digest is still keyed by the credential. Key by the owning entity's id.
 *
 * `CacheKeyTaintCollector` records, per node, candidate reads, assignments,
 * returns, calls and cache operations; this rule solves them over the whole
 * analysed set. A read is a SOURCE when the receiver's TYPE is a model whose
 * resolved cast encrypts the attribute — resolved here by
 * `ForbidCredentialCastBypassRule`'s declaration walk, so the two rules agree
 * on which column is a credential. The files that walk reads are declared to
 * the result cache, so a changed `casts()` body is seen without a cold cache
 * also where PHPStan reuses this rule's errors while the collected data is
 * unchanged (`reuseCollectedDataRuleErrors`, on in bleedingEdge). A SINK is
 * the key argument of a call on anything typed as a
 * Laravel cache handle (the `Illuminate\Contracts\Cache` / `Illuminate\Cache`
 * families, the `Cache` facade, the `cache()` helper) or on the `RateLimiter`,
 * which stores its counters under the key it is handed: the argument PHP binds
 * to the key parameter, named or positional, a spread array literal read as
 * its entries — every argument when any other spread or a missing name leaves
 * that unknown — read the way Laravel reads keys out of it (`getMultiple()` /
 * `deleteMultiple()` by an array's values, `put()` / `putMany()` / `set()` /
 * `setMultiple()` / `cache()` by its own keys, `get()` / `many()` by a string
 * key or else the value, and a raw `Store`'s `many()` by every value,
 * as the Redis, Memcached, database and DynamoDB stores do). A call into analysed
 * code yields the callee's return SUMMARY for the arguments at that call site,
 * so a shared key helper handed an id at one site and the credential at another
 * reports only the second.
 *
 * REACH — what the analysis follows: a named attribute read on a model-typed
 * receiver, or on the model branches of a union receiver (a property,
 * `getAttribute()`, array access — the name a literal or a value of one
 * constant string type); locals, and the keys a local map
 * holds; properties; the bodies of CLASS METHODS, their parameters bound per
 * call site and their returns; and a call into code it has no body for, read
 * from its arguments. Outside that reach, each a known false negative; a
 * bracketed name is the `Imprecision.php` fixture row pinning that shape:
 *   - an attribute named at runtime (`$vault->{$name}`, `getAttribute($name)`)
 *     [`missesAnAttributeNamedAtRuntime`];
 *   - an attribute returned by a model method the analysis has no body for —
 *     Eloquent's own bulk readers (`toArray()`, `only()`, `getAttributes()`),
 *     or a model outside the analysed paths
 *     [`missesAnAttributeReturnedByAModelMethodWithNoBody`];
 *   - a NAMED FUNCTION's body — a credential it reads for itself
 *     [`missesACredentialReadInsideANamedFunction`], or a parameter it hands to
 *     a cache sink [`missesACredentialHandedToANamedFunctionsSink`];
 *   - a closure's or arrow function's body, invoked or not
 *     [`missesACredentialReturnedByAClosure`];
 *   - dispatch through an interface or abstract method to what an
 *     implementation reads for itself — only the call's arguments count (on a
 *     union receiver, on top of what its analysed branches return)
 *     [`missesACredentialReadInsideAnInterfaceImplementation`];
 *   - a write into a variable by reference from inside a call (`preg_match()`'s
 *     matches) [`missesAMatchWrittenByReferenceInsideACall`];
 *   - a write to a property named at runtime (`$box->{$name} = …`)
 *     [`missesACredentialWrittenToADynamicProperty`];
 *   - array access on a cache handle (`$cache[$key]`)
 *     [`missesArrayAccessOnACacheHandle`], or a cache handle or method PHPStan
 *     cannot resolve — `app('cache')` without larastan, a `mixed` value, a
 *     dynamic method name [unpinned];
 *   - a cast added at runtime (`mergeCasts()`) [`missesACastAddedAtRuntime`],
 *     or a cast class other than the two above [unpinned].
 * A model whose casts this rule cannot read is NOT among them: a read of any
 * of its attributes — its id included — that reaches a cache key reports under
 * `forbidCredentialDerivedCacheKey.castMapUnreadable`, since whether that
 * attribute is encrypted cannot be told; a read that reaches no cache key does
 * not.
 *
 * False positives, each by construction, and each only ever adding a report:
 * the analysis is flow-insensitive but for one shape — a `$name = …;`
 * statement replaces every earlier value of `$name` for the reads after it in
 * its own statement list, unless the method holds a `goto` or the value came
 * through a reference or a closure — so a key reassigned inside a branch, even
 * on every branch, still reports; it is instance-insensitive — a property is
 * one slot shared by every instance of its class and its subclasses, so a
 * value object constructed from the credential anywhere taints its methods
 * everywhere; a map that reaches a sink through a call, a parameter, a
 * property or another map's entry counts its values as keys; a spread that
 * spreads again, or whose keys are not known, hands its whole value to every
 * parameter from its position on; and a value returned by a call that was
 * HANDED the credential — a provider response fetched with the API key —
 * carries the credential, so a key built from that response, or from a field
 * of it, reports.
 *
 * A sink inside a helper that receives the credential as a parameter reports
 * once, at the helper's line, whichever caller handed it the credential.
 *
 * A report whose credential passed a place between the read and the key ends
 * with that PATH, read to key, one `File.php:line` per write. Each slot keeps,
 * per label, only the write that first put the label there and the slot that
 * write read it from, so the path is the one the solve found first, not every
 * one; past PATH_CAP places between the ends, the middle is elided.
 *
 * Suppression: standard PHPStan inline-ignore mechanism on the identifier
 * `forbidCredentialDerivedCacheKey.keyFromEncryptedAttribute`.
 *
 * @phpstan-import-type Facts from CacheKeyTaintCollector
 * @phpstan-import-type Term from CacheKeyTaintCollector
 *
 * @phpstan-type Pointer array{'v', string, int|string}|array{'h'|'r'|'b'|'s', string}
 * @phpstan-type Labels array<string, Pointer>
 * @phpstan-type Held array<string, array{Pointer, string}>
 *
 * @implements Rule<CollectedDataNode>
 */
final class ForbidCredentialDerivedCacheKeyRule implements Rule
{
    private const string IDENTIFIER = 'forbidCredentialDerivedCacheKey.keyFromEncryptedAttribute';

    private const string UNVERIFIABLE_IDENTIFIER = 'forbidCredentialDerivedCacheKey.castMapUnreadable';

    /** Marks a label whose attribute sits on a model with unreadable casts; no class name starts with it. */
    private const string UNVERIFIABLE = '?';

    /** Marks a label as held by an object of unknown construction. */
    private const string UNKNOWN = 'u:';

    /** Marks a parameter whose labels a call site reads cleared of UNKNOWN; UNKNOWN on a parameter marks them. */
    private const string CLEARED = 'n:';

    /** Marks a value a later statement cannot replace; an array key no offset can take. */
    private const string UNKILLABLE = 'ref';

    /** Each half a local keeps apart => the prefix of its slot; no PHP variable name can start with one. */
    private const array LOCAL_SLOTS = ['v' => '', 'k' => '@keys:', 'e' => '@values:', 'i' => '@index:'];

    /** Places a path prints whole between its ends: the longest met on a consumer app had 16, with its cause in the middle. */
    private const int PATH_CAP = 20;

    /** @var array<string, array<string, true>> scope => parameter names, for every analysed method */
    private array $parameters = [];

    /** @var array<string, array<string, array{Term, array<string, array<string, Term>>}>> scope => call id => fallback term, callee => parameter => argument term */
    private array $calls = [];

    /** @var array<string, array<int|string, array{Held, array<string, true>}>> `scope|variable` => offset it was given at => labels, parameters */
    private array $values = [];

    /** @var array<string, array{Held, array<string, true>}> scope => labels, parameters of its return value */
    private array $returns = [];

    /** @var array<string, array<string, list<array{int, int, int}>>> scope => variable => assignment offset, statement end, list end */
    private array $kills = [];

    /** @var array<string, Held> heap slot => labels */
    private array $heap = [];

    /** @var array<string, Held> `scope|parameter` => labels bound at any call site */
    private array $bound = [];

    private bool $changed = false;

    /** @var array<string, true> property slots some analysed code writes */
    private array $written = [];

    /** @var Scope&DependencyTracker */
    private Scope $scope;

    public function __construct(
        private ForbidCredentialCastBypassRule $castReader,
    ) {}

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $this->scope = $scope;
        $this->parameters = [];
        $this->calls = [];
        $this->values = [];
        $this->returns = [];
        $this->kills = [];
        $this->heap = [];
        $this->bound = [];
        $this->written = [];

        $flows = [];
        $binds = [];
        $sinks = [];

        foreach ($node->get(CacheKeyTaintCollector::class) as $file => $collected) {
            foreach ($collected as $facts) {
                $this->index($facts, $file, $flows, $binds, $sinks);
            }
        }

        do {
            $this->changed = false;

            foreach ($flows as [$scopeKey, $target, $term, $at, $place]) {
                $this->flow($scopeKey, $target, $term, $at, $place);
            }

            foreach ($binds as [$scopeKey, $callee, $parameter, $term, $place]) {
                $slot = $callee . '|' . $parameter;
                $this->bound[$slot] = $this->held($this->bound[$slot] ?? [], $this->concrete($this->evaluate($term, $scopeKey), $scopeKey), $place);
            }
        } while ($this->changed);

        return $this->errors($sinks);
    }

    /**
     * @param Facts                                                               $facts
     * @param list<array{string, string, Term, int|null, string}>                 $flows
     * @param list<array{string, string, string, Term, string}>                   $binds
     * @param array<string, array<int, array<string, list<array{string, Term}>>>> $sinks
     */
    private function index(array $facts, string $file, array &$flows, array &$binds, array &$sinks): void
    {
        $scopeKey = $facts['scope'];

        if (array_key_exists('params', $facts)) {
            $this->parameters[$scopeKey] = [];

            foreach ($facts['params'] as $parameter) {
                $this->parameters[$scopeKey][$parameter] = true;
            }
        }

        foreach ($facts['kills'] ?? [] as [$variable, $at, $statementEnd, $listEnd]) {
            $this->kills[$scopeKey][$variable][] = [$at, $statementEnd, $listEnd];
        }

        $place = basename($file) . ':';

        foreach ($facts['flows'] ?? [] as [$target, $term, $at, $line]) {
            $flows[] = [$scopeKey, $target, $term, $at, $place . $line];

            if (str_starts_with($target, 'p|')) {
                $this->written[$target] = true;
            }
        }

        if (array_key_exists('call', $facts)) {
            $this->calls[$scopeKey][$facts['call'][0]] = [$facts['call'][1], $facts['call'][2]];

            foreach ($facts['call'][2] as $callee => $arguments) {
                foreach ($arguments as $parameter => $term) {
                    $binds[] = [$scopeKey, $callee, $parameter, $term, $place . $facts['call'][3]];
                }
            }
        }

        if (array_key_exists('sink', $facts)) {
            [$method, $line, $term] = $facts['sink'];
            $sinks[$file][$line][$method][] = [$scopeKey, $term];
        }
    }

    /**
     * @param Term $term
     */
    private function flow(string $scopeKey, string $target, array $term, ?int $at, string $place): void
    {
        $value = $this->evaluate($term, $scopeKey);

        if ($target === 'r') {
            $this->returns[$scopeKey] = [
                $this->held($this->returns[$scopeKey][0] ?? [], $value[0], $place),
                $this->merged($this->returns[$scopeKey][1] ?? [], $value[1]),
            ];

            return;
        }

        $half = $target[0];

        if ($target[1] === '|' && ($half === '*' || isset(self::LOCAL_SLOTS[$half]))) {
            $given = $at ?? self::UNKILLABLE;

            foreach ($half === '*' ? self::LOCAL_SLOTS : [self::LOCAL_SLOTS[$half]] as $prefix) {
                $slot = $scopeKey . '|' . $prefix . mb_substr($target, 2);
                $this->values[$slot][$given] = [
                    $this->held($this->values[$slot][$given][0] ?? [], $value[0], $place),
                    $this->merged($this->values[$slot][$given][1] ?? [], $value[1]),
                ];
            }

            return;
        }

        $this->heap[$target] = $this->held($this->heap[$target] ?? [], $this->concrete($value, $scopeKey), $place);
    }

    /**
     * A term's value inside one scope: the labels it certainly carries, and the
     * scope's own parameters it depends on — resolved per call site by a
     * caller, and by every call site at once where the value leaves the call
     * (into a property, or into a cache key inside this very method).
     *
     * @param Term $term
     *
     * @return array{Labels, array<string, true>}
     */
    private function evaluate(array $term, string $scopeKey): array
    {
        $labels = [];
        $parameters = [];

        foreach ($term as $atom) {
            [$kind, $name] = $atom;
            [$atomLabels, $atomParameters] = isset($atom[2]) && is_array($atom[2]) ? match ($kind) {
                'n' => $this->built($name, $atom[2], $scopeKey),
                'f' => $this->objectless($this->guarded($name, $atom[2], $scopeKey)),
                default => $this->guarded($name, $atom[2], $scopeKey),
            } : match ($kind) {
                's' => [$this->source($name), []],
                'h' => [$this->read($this->heap[$name] ?? [], 'h', $name), []],
                'c' => $this->callValue($name, $scopeKey),
                'q' => $this->objectless($this->callValue($name, $scopeKey)),
                default => $this->variable($scopeKey, self::LOCAL_SLOTS[$kind] . $name, $name, $atom[2] ?? null),
            };

            $labels += $atomLabels;
            $parameters += $atomParameters;
        }

        return [$labels, $parameters];
    }

    /**
     * @return Labels the candidate's label when its model's resolved cast encrypts the attribute
     */
    private function source(string $candidate): array
    {
        [$model, $attribute, $readAt] = explode('|', $candidate, 3);

        $label = sprintf('%s::$%s (read at %s)', $model, $attribute, $readAt);

        foreach ($this->castReader->castSourceFilesOf($model) as $file) {
            $this->scope->trackFileDependency($file);
        }

        if (in_array($attribute, $this->castReader->encryptedAttributesOf($model), true)) {
            return [$label => ['s', $readAt]];
        }

        return $this->castReader->castMapUnreadable($model) ? [self::UNVERIFIABLE . $label => ['s', $readAt]] : [];
    }

    /**
     * Every value the variable is given that can still hold at the read
     * offset; with no offset, every value it is ever given. A parameter's
     * own value is given at offset -1, before the body.
     *
     * @return array{Labels, array<string, true>}
     */
    private function variable(string $scopeKey, string $slot, string $name, ?int $readAt): array
    {
        $labels = [];
        $parameters = [];
        $key = $scopeKey . '|' . $slot;

        foreach ($this->values[$key] ?? [] as $givenAt => [$givenLabels, $givenParameters]) {
            if (!$this->replaced($scopeKey, $name, $givenAt, $readAt)) {
                $labels += $givenLabels === [] ? [] : array_fill_keys(array_keys($givenLabels), ['v', $key, $givenAt]);
                $parameters += $givenParameters;
            }
        }

        if (isset($this->parameters[$scopeKey][$name]) && !$this->replaced($scopeKey, $name, -1, $readAt)) {
            $parameters[$name] = true;
        }

        return [$labels, $parameters];
    }

    /**
     * Whether a `$name = …;` statement stands between a value given at one
     * offset and a read at another: the read follows the statement in its
     * statement list, and the value was not given later in that list.
     */
    private function replaced(string $scopeKey, string $name, int|string $givenAt, ?int $readAt): bool
    {
        if ($readAt === null || $givenAt === self::UNKILLABLE) {
            return false;
        }

        foreach ($this->kills[$scopeKey][$name] ?? [] as [$at, $statementEnd, $listEnd]) {
            if ($statementEnd < $readAt && $readAt <= $listEnd && $givenAt !== $at && ($givenAt <= $statementEnd || $givenAt > $listEnd)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Term $term
     *
     * @return array{Labels, array<string, true>}
     */
    private function guarded(string $slots, array $term, string $scopeKey): array
    {
        foreach (explode(',', $slots) as $slot) {
            if (isset($this->written[$slot])) {
                $held = $this->concrete($this->evaluate($term, $scopeKey), $scopeKey);
                $kept = [];

                foreach ($held as $label => $pointer) {
                    if (str_starts_with($label, self::UNKNOWN)) {
                        $kept[$label] = $pointer;
                        $kept[mb_substr($label, 2)] = $held[mb_substr($label, 2)] ?? $pointer;
                    }
                }

                return [$kept, []];
            }
        }

        return $this->evaluate($term, $scopeKey);
    }

    /**
     * A `new`'s arguments: marked as held by an object of unknown construction
     * when the constructor is not analysed code, and cleared of that mark when
     * it is, since that object's fields are its constructor's slots.
     *
     * @param Term $term
     *
     * @return array{Labels, array<string, true>}
     */
    private function built(string $callId, array $term, string $scopeKey): array
    {
        [$labels, $parameters] = $this->evaluate($term, $scopeKey);

        $mark = $this->unanalysed($this->calls[$scopeKey][$callId][1] ?? []) ? self::UNKNOWN : self::CLEARED;

        return [$this->marked($mark, $labels), $this->markedParameters($mark, $parameters)];
    }

    /**
     * A value that can hold no object carries no UNKNOWN mark.
     *
     * @param array{Labels, array<string, true>} $value
     *
     * @return array{Labels, array<string, true>}
     */
    private function objectless(array $value): array
    {
        if ($value[1] === [] && $value[0] === []) {
            return $value;
        }

        return [$this->cleared($value[0]), $this->markedParameters(self::CLEARED, $value[1])];
    }

    /**
     * @param array<string, array<string, Term>> $callees
     */
    private function unanalysed(array $callees): bool
    {
        return $callees === [] || array_any(array_keys($callees), fn(string $callee): bool => !array_key_exists($callee, $this->parameters));
    }

    /**
     * @param Labels $labels
     *
     * @return Labels the labels, each also as held by an object of unknown construction
     */
    private function unknown(array $labels): array
    {
        foreach ($labels as $label => $pointer) {
            if (!str_starts_with($label, self::UNKNOWN)) {
                $labels[self::UNKNOWN . $label] ??= $pointer;
            }
        }

        return $labels;
    }

    /**
     * @param Labels $labels
     *
     * @return Labels
     */
    private function cleared(array $labels): array
    {
        foreach (array_keys($labels) as $label) {
            if (str_starts_with($label, self::UNKNOWN)) {
                unset($labels[$label]);
            }
        }

        return $labels;
    }

    /**
     * @param Labels $labels
     *
     * @return Labels
     */
    private function marked(string $mark, array $labels): array
    {
        return match ($mark) {
            self::UNKNOWN => $this->unknown($labels),
            self::CLEARED => $this->cleared($labels),
            default => $labels,
        };
    }

    /**
     * A parameter a value depends on, with the mark its labels take once a
     * call site resolves it: the last mark applied wins.
     *
     * @param array<string, true> $parameters
     *
     * @return array<string, true>
     */
    private function markedParameters(string $mark, array $parameters): array
    {
        if ($parameters === []) {
            return [];
        }

        $marked = [];

        foreach (array_keys($parameters) as $parameter) {
            $marked[$mark . $this->bare($parameter)] = true;
        }

        return $marked;
    }

    private function mark(string $parameter): string
    {
        return ($parameter[1] ?? '') === ':' ? mb_substr($parameter, 0, 2) : '';
    }

    private function bare(string $parameter): string
    {
        return ($parameter[1] ?? '') === ':' ? mb_substr($parameter, 2) : $parameter;
    }

    /**
     * @return array{Labels, array<string, true>}
     */
    private function callValue(string $callId, string $scopeKey): array
    {
        [$fallback, $callees] = $this->calls[$scopeKey][$callId] ?? [[], []];
        $labels = [];
        $parameters = [];
        $unanalysed = $callees === [];

        foreach ($callees as $callee => $arguments) {
            if (!array_key_exists($callee, $this->parameters)) {
                $unanalysed = true;

                continue;
            }

            [$returned, $dependsOn] = $this->returns[$callee] ?? [[], []];
            $labels += $this->read($returned, 'r', $callee);

            foreach (array_keys($dependsOn) as $parameter) {
                $mark = $this->mark($parameter);
                [$argumentLabels, $argumentParameters] = $this->evaluate($arguments[$mark === '' ? $parameter : mb_substr($parameter, 2)] ?? [], $scopeKey);

                if ($mark === '') {
                    $labels += $argumentLabels;
                    $parameters += $argumentParameters;

                    continue;
                }

                $labels += $this->marked($mark, $argumentLabels);
                $parameters += $this->markedParameters($mark, $argumentParameters);
            }
        }

        // A dispatch path with no collected body is read from its arguments, whatever the analysed paths return.
        if ($unanalysed) {
            [$fallbackLabels, $fallbackParameters] = $this->evaluate($fallback, $scopeKey);
            $labels += $this->unknown($fallbackLabels);
            $parameters += $this->markedParameters(self::UNKNOWN, $fallbackParameters);
        }

        return [$labels, $parameters];
    }

    /**
     * @param array{Labels, array<string, true>} $value
     *
     * @return Labels
     */
    private function concrete(array $value, string $scopeKey): array
    {
        $labels = $value[0];

        foreach (array_keys($value[1]) as $parameter) {
            $slot = $scopeKey . '|' . $this->bare($parameter);
            $bound = $this->read($this->bound[$slot] ?? [], 'b', $slot);
            $labels += $this->marked($this->mark($parameter), $bound);
        }

        return $labels;
    }

    /**
     * @param Held        $held
     * @param 'h'|'r'|'b' $kind
     *
     * @return Labels every label the slot holds, read from it
     */
    private function read(array $held, string $kind, string $slot): array
    {
        return $held === [] ? [] : array_fill_keys(array_keys($held), [$kind, $slot]);
    }

    /**
     * @param Held   $into
     * @param Labels $from
     *
     * @return Held the labels new to the slot kept with the place that wrote them and the slot they were read from
     */
    private function held(array $into, array $from, string $place): array
    {
        foreach ($from as $label => $pointer) {
            if (!array_key_exists($label, $into)) {
                $into[$label] = [$pointer, $place];
                $this->changed = true;
            }
        }

        return $into;
    }

    /**
     * @param array<string, true> $into
     * @param array<string, true> $from
     *
     * @return array<string, true>
     */
    private function merged(array $into, array $from): array
    {
        foreach (array_keys($from) as $label) {
            if (!array_key_exists($label, $into)) {
                $into[$label] = true;
                $this->changed = true;
            }
        }

        return $into;
    }

    /**
     * @param array<string, array<int, array<string, list<array{string, Term}>>>> $sinks
     *
     * @return list<IdentifierRuleError>
     */
    private function errors(array $sinks): array
    {
        $errors = [];

        foreach ($sinks as $file => $lines) {
            foreach ($lines as $line => $methods) {
                foreach ($methods as $method => $occurrences) {
                    $error = $this->error($file, $line, $method, $occurrences);

                    if ($error !== null) {
                        $errors[] = $error;
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * @param list<array{string, Term}> $occurrences the sink's term once per scope it was analysed in
     */
    private function error(string $file, int $line, string $method, array $occurrences): ?IdentifierRuleError
    {
        $labels = [];

        foreach ($occurrences as [$scopeKey, $term]) {
            $labels += $this->concrete($this->evaluate($term, $scopeKey), $scopeKey);
        }

        $labels = $this->cleared($labels);
        $unverifiable = [];

        foreach (array_keys($labels) as $label) {
            if (str_starts_with($label, self::UNVERIFIABLE)) {
                unset($labels[$label]);
                $unverifiable[] = mb_substr($label, 1);
            }
        }

        if ($labels !== []) {
            ksort($labels);
            $paths = [];

            foreach ($labels as $label => $pointer) {
                $path = $this->path($label, $pointer, basename($file) . ':' . $line);

                if ($path !== null) {
                    $paths[$path] = true;
                }
            }

            return RuleErrorBuilder::message(sprintf(
                "Cache key passed to %s() derives from the encrypted attribute %s. Key the cache by the owning entity's id (war-room Principle 10): a digest of the credential is still keyed by it, lands in the cache store, and outlives a rotation.",
                $method,
                implode(', ', array_keys($labels)),
            ) . ($paths === [] ? '' : ' Path: ' . implode('; ', array_keys($paths)) . '.'))
                ->identifier(self::IDENTIFIER)
                ->file($file)
                ->line($line)
                ->build();
        }

        if ($unverifiable === []) {
            return null;
        }

        sort($unverifiable);

        return RuleErrorBuilder::message(sprintf(
            "Cache key passed to %s() derives from %s, an attribute of a model whose casts this rule cannot read, so whether it is encrypted is unknown. Restate the model's casts as literal string pairs, or suppress %s here if the key is known safe.",
            $method,
            implode(', ', $unverifiable),
            self::UNVERIFIABLE_IDENTIFIER,
        ))
            ->identifier(self::UNVERIFIABLE_IDENTIFIER)
            ->file($file)
            ->line($line)
            ->build();
    }

    /**
     * The places a label passed from its read to the key at `$sink`; null when
     * none lies between the two, which the message already gives.
     *
     * @param Pointer $pointer
     */
    private function path(string $label, array $pointer, string $sink): ?string
    {
        $places = [$sink];

        while ($pointer[0] !== 's') {
            [$pointer, $place] = match ($pointer[0]) {
                'v' => $this->values[$pointer[1]][$pointer[2]][0][$label],
                'h' => $this->heap[$pointer[1]][$label],
                'r' => $this->returns[$pointer[1]][0][$label],
                'b' => $this->bound[$pointer[1]][$label],
            };

            if ($place !== $places[count($places) - 1]) {
                $places[] = $place;
            }
        }

        if ($pointer[1] !== $places[count($places) - 1]) {
            $places[] = $pointer[1];
        }

        if (count($places) < 3) {
            return null;
        }

        $places = array_reverse($places);
        $between = array_slice($places, 1, -1);

        if (count($between) > self::PATH_CAP) {
            $between = [...array_slice($between, 0, self::PATH_CAP / 2), '...', ...array_slice($between, -self::PATH_CAP / 2)];
        }

        return implode(' -> ', [$places[0], ...$between, $places[count($places) - 1]]);
    }
}
