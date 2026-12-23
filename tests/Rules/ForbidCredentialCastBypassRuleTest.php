<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use Composer\InstalledVersions;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Parser\CleaningParser;
use PHPStan\Parser\Parser;
use PHPStan\Parser\RichParser;
use PHPStan\Php\PhpVersion;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ReflectionClass;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidCredentialCastBypassRule;
use ScriptDevelopment\PhpstanWarroomRules\Tests\Support\BodyStrippingParser;
use ScriptDevelopment\PhpstanWarroomRules\Tests\Support\ThrowingParser;

use function array_intersect;
use function array_key_exists;
use function array_keys;
use function array_map;
use function array_values;
use function basename;
use function count;
use function dirname;
use function explode;
use function file_get_contents;
use function glob;
use function in_array;
use function is_array;
use function is_string;
use function mb_ltrim;
use function mb_strtolower;
use function preg_match;
use function preg_match_all;
use function realpath;
use function sort;
use function sprintf;
use function str_contains;

/**
 * @extends RuleTestCase<ForbidCredentialCastBypassRule>
 */
final class ForbidCredentialCastBypassRuleTest extends RuleTestCase
{
    private const string MESSAGE = "Attribute '%s' on %s carries the '%s' cast, but %s() is a query-builder write that bypasses the cast and stores the raw value. Write it through the model path instead (assign the attribute and save the model).";

    private const string BUILDER_WRITES = __DIR__ . '/../Fixtures/CredentialCastBypass/BuilderWrites.php';

    private const string CLEAN_WRITES = __DIR__ . '/../Fixtures/CredentialCastBypass/CleanWrites.php';

    private const string RAW_TABLE_WRITES = __DIR__ . '/../Fixtures/CredentialCastBypass/RawTableWrites.php';

    private const string SINGLE_UNCAST_WRITE = __DIR__ . '/../Fixtures/CredentialCastBypass/SingleUncastWrite.php';

    private const string UNREADABLE_MESSAGE = 'Cannot verify this write against %s: the PHP declaring %s could not be located or parsed, so the credential-cast map is incomplete and a hashed/encrypted column in this payload would go unreported. Fix the source, or suppress forbidCredentialCastBypass.modelSourceUnreadable here if the write is known safe.';

    private const string INCOMPLETE_MESSAGE = 'Cannot verify this write against %s: %s declares casts in a form this rule cannot read (a casts() return or a $casts default carrying no array literal, such as a class constant or a helper call), so the credential-cast map is incomplete and a hashed/encrypted column in this payload would go unreported. Restate the credential columns as literal string pairs, or suppress forbidCredentialCastBypass.castMapIncomplete here if the write is known safe.';

    private const string CONFIGURED_MODEL_MISSING_MESSAGE = 'Cannot verify this write: credentialCastTableModels maps this table to %s, which does not exist, so no credential-cast map could be read and a hashed/encrypted column in this payload would go unreported. Fix the FQCN in the parameter, or remove the mapping if the table is no longer covered.';

    private const string UNINTERPRETABLE_CAST_WRITES = __DIR__ . '/../Fixtures/CredentialCastBypass/UninterpretableCastWrites.php';

    private const string CAST_DISPATCH_WRITES = __DIR__ . '/../Fixtures/CredentialCastBypass/CastDispatchWrites.php';

    private const string STRIPPED_CAST_WRITES = __DIR__ . '/../Fixtures/CredentialCastBypass/StrippedCastWrites.php';

    private const string STRIPPED_CAST_MODEL = __DIR__ . '/../Fixtures/CredentialCastBypass/StrippedCastModel.php';

    private const string DISPATCH_NAMESPACE = 'App\Models\CredentialCastBypass\Dispatch\\';

    /**
     * Verbs that postdate this package's MINIMUM Laravel, mapped to the release
     * that introduced them. Absent on the lowest-supported leg and present on
     * the newest, and the test asserts both directions rather than treating an
     * absence as permission to stop checking.
     *
     * ENUMERATED rather than guessed, against both supported majors: every one
     * of the rule's 17 verbs resolves on `illuminate/database` 13.20, and
     * exactly these three are absent on 12.68. `updateFrom`,
     * `incrementOrCreate` and the non-`Each` quiet variants are already present
     * on 12, which is why probing one quiet verb and generalising from it was
     * wrong. Keys are lower-case, matching the rule's folded `WRITE_METHODS`.
     *
     * @var array<string, string>
     */
    private const array VERSION_GATED_METHODS = [
        'insertorignorereturning' => 'illuminate/database 13.x',
        'incrementeachquietly' => 'illuminate/database 13.x',
        'decrementeachquietly' => 'illuminate/database 13.x',
    ];

    /** The one write site in the shape fixture with no table row — see its test. */
    private const string DOCUMENTED_FALSE_NEGATIVE = 'MergesCastsInConstructor';

    /**
     * The cast-declaration shape table, in the fixture's own order.
     *
     * `payload` is fixture CONTENT — the columns that shape's write names.
     * `naive` is what a merge-every-declaration reading of the ancestry would
     * flag, recorded ONLY as the denominator for
     * `testTheRuleAgreesWithPhpsOwnCastResolutionForEveryDeclarationShape`: it
     * is never asserted as behaviour, and its job is to fail loudly if the table
     * ever stops distinguishing the two readings. The EXPECTATION is computed
     * from PHP, never written here.
     *
     * @var array<string, array{payload: list<string>, naive: list<string>}>
     */
    private const array CAST_DISPATCH_TABLE = [
        // Both readings agree: the declaration that runs is the only one there is.
        'LeafMethod' => ['payload' => ['password'], 'naive' => ['password']],
        'InheritedMethod' => ['payload' => ['password'], 'naive' => ['password']],
        // Dispatch stops at the override, so the parent's `password` cast does
        // not exist — the merge reading invents it.
        'ReplacingOverride' => ['payload' => ['password'], 'naive' => ['password']],
        // The same replacement naming the parent's own column: a key collision
        // hides the merge reading's error, which is why the row above exists.
        'ReplacingOverrideSameColumn' => ['payload' => ['password'], 'naive' => []],
        'PassThroughOverride' => ['payload' => ['password'], 'naive' => ['password']],
        'ComposingOverride' => ['payload' => ['password', 'api_token'], 'naive' => ['password', 'api_token']],
        'SpreadingOverride' => ['payload' => ['password', 'api_token'], 'naive' => ['password', 'api_token']],
        // Nearest wins on a shared column: the leaf downgrades what it composed.
        'ComposingOverrideShadowingParent' => ['payload' => ['password'], 'naive' => ['password']],
        // Two hops from the declaration, through a silent middle.
        'TwoHopInherited' => ['payload' => ['password'], 'naive' => ['password']],
        // A foreign static call is not `parent::casts()`, so the walk stops.
        'ReplacingOverrideWithForeignStaticCall' => ['payload' => ['password'], 'naive' => ['password']],
        // Trait adaptation: a first-match walk over the imported traits picks the
        // EXCLUDED declaration and reports a cast the model does not have.
        'TraitMethodExcludedByInsteadOf' => ['payload' => ['password'], 'naive' => ['password']],
        // A `parent::casts()` whose result is discarded contributes nothing.
        'DiscardedParentCastsCall' => ['payload' => ['password'], 'naive' => ['password']],
        // ...but one captured in a variable does — the fail-open guard.
        'ParentCastsCapturedInVariable' => ['payload' => ['password', 'api_token'], 'naive' => ['password', 'api_token']],
        // Branches disagreeing on one column: the credential cast wins.
        'ConditionalReturnsDisagreeing' => ['payload' => ['password'], 'naive' => ['password']],
        'PropertyBase' => ['payload' => ['password'], 'naive' => ['password']],
        // A property IS inherited, unlike a replaced method body.
        'InheritedProperty' => ['payload' => ['password'], 'naive' => ['password']],
        // PHP keeps ONE property declaration; the merge reading keeps both.
        'RedeclaringProperty' => ['payload' => ['password'], 'naive' => ['password']],
        // `array_merge($this->casts, $this->casts())` — the method always wins,
        // whichever form the author wrote first.
        'PropertyThenMethod' => ['payload' => ['password'], 'naive' => []],
        // The same with a `::class` cast, which the string-only reading skipped,
        // letting the property's replaced credential cast survive.
        'PropertyThenClassCastMethod' => ['payload' => ['password'], 'naive' => ['password']],
        // The method half wins even when the method comes from a TRAIT and the
        // property from the class — a shape no formatter can reorder away.
        'TraitMethodAndClassProperty' => ['payload' => ['password'], 'naive' => ['password']],
        // A class-declared `casts()` means the trait's body never runs.
        'TraitMethodOverridden' => ['payload' => ['trait_method_secret'], 'naive' => ['trait_method_secret']],
        'TraitMethodInherited' => ['payload' => ['trait_method_secret'], 'naive' => ['trait_method_secret']],
        'GrandMethodBase' => ['payload' => ['grand_secret'], 'naive' => ['grand_secret']],
        'MidReplacing' => ['payload' => ['grand_secret'], 'naive' => ['grand_secret']],
        // Composes with a parent that CUT the chain: walking up on a parent call
        // is not walking the whole ancestry.
        'LeafComposingOverMidReplacing' => [
            'payload' => ['grand_secret', 'mid_plain', 'leaf_secret'],
            'naive' => ['grand_secret', 'leaf_secret'],
        ],
        // crit `50c32bffef61`: an encrypting CLASS cast still encrypts, so a
        // builder write bypasses it exactly as it bypasses the string form.
        'PropertyEncryptedThenEncryptingClassCastMethod' => ['payload' => ['secret'], 'naive' => ['secret']],
        'EncryptingCollectionClassCast' => ['payload' => ['secret'], 'naive' => ['secret']],
        'EncryptingClassCastAsString' => ['payload' => ['secret', 'history'], 'naive' => ['secret', 'history']],
        // crit `95d3951f0838`: a key AFTER the parent's map loses to nothing, a
        // key BEFORE it loses to the parent — `...`, `array_merge()` and `+`
        // each order the two differently.
        'SpreadParentAfterClassCast' => ['payload' => ['password'], 'naive' => []],
        'SpreadParentAfterStringCast' => ['payload' => ['password'], 'naive' => []],
        'SpreadParentBeforeClassCast' => ['payload' => ['password'], 'naive' => []],
        'ArrayMergeParentLast' => ['payload' => ['password'], 'naive' => []],
        'UnionOperatorParentFirst' => ['payload' => ['password'], 'naive' => []],
        'UnionOperatorChildFirst' => ['payload' => ['password'], 'naive' => []],
        'SpreadOfLiteralAfterParent' => ['payload' => ['password', 'api_token'], 'naive' => ['password', 'api_token']],
        'ParentCastsVariableMergedLast' => ['payload' => ['password'], 'naive' => []],
        // Captured through a spread and merged first: the body's keys go over it.
        'ParentCastsCapturedButNotPlaced' => ['payload' => ['password', 'api_token'], 'naive' => ['password', 'api_token']],
        // A ternary's branches are alternatives: the credential cast wins even
        // when it comes first in the source.
        'TernaryReturnDisagreeing' => ['payload' => ['password'], 'naive' => ['password']],
        // PR #80 crit round 1: a variable carries the value of its LAST
        // assignment, and a branch is evaluated in its own override order.
        // crit `82492259914e`
        'ReassignedParentVariable' => ['payload' => ['password'], 'naive' => []],
        'ParentVariableAliased' => ['payload' => ['password'], 'naive' => []],
        // crit `928862a53b89`
        'SpreadCapturedParentMergedLast' => ['payload' => ['password'], 'naive' => []],
        'UnionCapturedParentMergedLast' => ['payload' => ['password', 'api_token'], 'naive' => ['api_token']],
        'ArrayMergeCapturedChildLast' => ['payload' => ['password'], 'naive' => []],
        'DimAssignDowngradesParent' => ['payload' => ['password'], 'naive' => ['password']],
        'UnsetRemovesParentKey' => ['payload' => ['password'], 'naive' => ['password']],
        'PlusAssignParent' => ['payload' => ['password', 'api_token'], 'naive' => ['api_token']],
        'ArrayReplaceParentLast' => ['payload' => ['password'], 'naive' => []],
        // crit `2d2a63cfcd62`
        'TernaryBranchSpreadsParent' => ['payload' => ['password'], 'naive' => []],
        'MatchArmSpreadsParent' => ['payload' => ['password'], 'naive' => []],
        'ShortTernaryParent' => ['payload' => ['password'], 'naive' => []],
        'CoalesceOverOpaqueProperty' => ['payload' => ['password'], 'naive' => []],
        'TernaryLayerMergedLast' => ['payload' => ['password'], 'naive' => []],
        // Exact, not fail-closed: a fail-closed reading reports these.
        'TernaryBranchesBothPlain' => ['payload' => ['password'], 'naive' => []],
        'MatchArmsBothPlain' => ['payload' => ['password'], 'naive' => []],
        'ShortTernaryPlain' => ['payload' => ['password'], 'naive' => []],
        'CoalesceBranchesPlain' => ['payload' => ['password'], 'naive' => []],
        'CoalesceAssignKeepsParent' => ['payload' => ['password'], 'naive' => []],
        // Fail-closed: where the rule cannot place a value, a credential wins.
        'ReassignedInsideBranch' => ['payload' => ['password'], 'naive' => []],
        'WildLayerOverParent' => ['payload' => ['password'], 'naive' => []],
        'ParentHeldInProperty' => ['payload' => ['password'], 'naive' => []],
        'ParentMergedInsideLoop' => ['payload' => ['password'], 'naive' => []],
    ];

    /**
     * Table-to-model map used by the `DB::table()` tests. Left null so the
     * default (empty map, `DB::table()` silent) is what every other test sees.
     *
     * @var array<string, string>|null
     */
    private ?array $tableModelOverride = null;

    /**
     * When set, `getRule()` injects a parser that throws for any file whose path
     * ends with this suffix — the only way to exercise the unreadable-source
     * branch without shipping a syntactically broken fixture (which would break
     * the classmap for the whole suite).
     */
    private ?string $unparsableFileSuffix = null;

    /**
     * When set, `getRule()` injects a parser that routes any file whose path
     * ends with this suffix through PHPStan's real `CleaningParser` — the AST a
     * consumer gets for a model OUTSIDE the current invocation's analysed set.
     *
     * This cannot be reproduced through `analyse()` alone, however the analysed
     * list is arranged: `PHPStan\Testing\TestCase.neon` overrides
     * `currentPhpVersionSimpleParser!` to `@currentPhpVersionRichParser`, so the
     * path-routing parser's not-analysed branch hands back an UN-stripped AST in
     * every `RuleTestCase`. That override is why this rule's whole fixture
     * corpus passed while the shipped rule was inert in consumers, and it is
     * asserted below rather than left as a comment.
     */
    private ?string $bodyStrippedFileSuffix = null;

    /**
     * When set, `getRule()` returns this instance instead of constructing one —
     * so the container-resolution test can run the NEON-wired rule end to end
     * rather than only inspecting it.
     */
    private ?ForbidCredentialCastBypassRule $ruleOverride = null;

    // ---------------------------------------------------------------- RED ---

    public function testHashedCastColumnInBuilderUpdateIsFlagged(): void
    {
        $this->analyse([self::BUILDER_WRITES], [
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 25],
            [sprintf(self::MESSAGE, 'api_token', 'App\Models\CredentialCastBypass\User', 'encrypted', 'update'), 30],
            [sprintf(self::MESSAGE, 'recovery_codes', 'App\Models\CredentialCastBypass\User', 'encrypted:array', 'update'), 35],
            [sprintf(self::MESSAGE, 'secret', 'App\Models\CredentialCastBypass\ApiKey', 'encrypted', 'update'), 40],
            [sprintf(self::MESSAGE, 'passphrase', 'App\Models\CredentialCastBypass\Vault', 'hashed', 'update'), 45],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 52],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'insert'), 57],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'upsert'), 65],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'updateOrInsert'), 70],
            [sprintf(self::MESSAGE, 'secret', 'App\Models\CredentialCastBypass\ApiKey', 'encrypted', 'update'), 75],
            [sprintf(self::MESSAGE, 'trait_secret', 'App\Models\CredentialCastBypass\TraitCastModel', 'hashed', 'update'), 80],
            [sprintf(self::MESSAGE, 'trait_notes', 'App\Models\CredentialCastBypass\TraitCastModel', 'encrypted', 'update'), 85],
            [sprintf(self::MESSAGE, 'api_token', 'App\Models\CredentialCastBypass\User', 'encrypted', 'update'), 90],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 90],
            // crit round 2, issue 1 — the leaf's OWN cast, added through
            // `array_merge(parent::casts(), …)`. Silent before the fix while
            // line 97's inherited cast fired, so the same model was
            // half-enforced.
            [sprintf(self::MESSAGE, 'composed_secret', 'App\Models\CredentialCastBypass\ComposedCastModel', 'hashed', 'update'), 95],
            [sprintf(self::MESSAGE, 'passphrase', 'App\Models\CredentialCastBypass\ComposedCastModel', 'hashed', 'update'), 100],
            [sprintf(self::MESSAGE, 'spread_secret', 'App\Models\CredentialCastBypass\SpreadCastModel', 'encrypted', 'update'), 105],
            // Composed maps must contribute their OWN pairs and nothing else —
            // the nested and callback literals on this model are pinned clean in
            // testModelPathAndNonCredentialWritesAreClean.
            [sprintf(self::MESSAGE, 'real_secret', 'App\Models\CredentialCastBypass\NestedLiteralCastModel', 'hashed', 'update'), 110],
            // Verbs that were on the list with no site of their own, so a
            // regression dropping either would not have shown up anywhere.
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'insertOrIgnore'), 120],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'insertGetId'), 125],
            // The increment family: the counter column is innocent, the EXTRA
            // payload is an ordinary uncast write that reaches SQL through
            // `update(array_merge($columns, $extra))`.
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 136],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'decrement'), 141],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'incrementEach'), 146],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'decrementEach'), 151],
            // A NAMED argument sits at a different index than its parameter's
            // position, so a position-only reading is silent here.
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 165],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 170],
            // A named argument AFTER the payload must not blind the payload's own
            // positional read.
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'upsert'), 179],
            // Postgres-only payload writes, forwarded by Eloquent's __call.
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'updateFrom'), 189],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'insertOrIgnoreReturning'), 194],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'incrementOrCreate'), 204],
            // MODEL receivers — the one family where the model path bypasses
            // casts, so the receiver type gate must not exclude them.
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 216],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'decrementEach'), 221],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'incrementQuietly'), 226],
            // Union receiver, castless branch first: reading only the first
            // branch reports nothing while the other branch writes plaintext.
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 240],
            // WR-2188 — a verb PHP dispatches case-insensitively must not slip
            // the lookup; the error names the identifier as written.
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'UPDATE'), 249],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'Insert'), 254],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'INCREMENT'), 259],
            [sprintf(self::MESSAGE, 'passphrase', 'App\Models\CredentialCastBypass\CaseFoldedCastsModel', 'hashed', 'update'), 267],
            [sprintf(self::MESSAGE, 'folded_secret', 'App\Models\CredentialCastBypass\CaseFoldedCastsModel', 'hashed', 'update'), 267],
        ]);
    }

    public function testRawTableWriteIsFlaggedOnlyForMappedTables(): void
    {
        $this->tableModelOverride = ['users' => 'App\Models\CredentialCastBypass\User'];

        $this->analyse([self::RAW_TABLE_WRITES], [
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 18],
            [sprintf(self::MESSAGE, 'api_token', 'App\Models\CredentialCastBypass\User', 'encrypted', 'update'), 23],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 33],
            // WR-2188 — `->TABLE()` resolves the table like `->table()`.
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 63],
        ]);
    }

    public function testAUnionOfABuilderAndARelationIsCheckedBranchByBranch(): void
    {
        $this->analyse([__DIR__ . '/../Fixtures/CredentialCastBypass/Pwr0021UnionReceivers.php'], [
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 19],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 27],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 34],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 41],
        ]);
    }

    public function testTheNearestTableSettingCallNamesTheTable(): void
    {
        $this->tableModelOverride = [
            'users' => 'App\Models\CredentialCastBypass\User',
            'articles' => 'App\Models\CredentialCastBypass\Article',
        ];

        $this->analyse([__DIR__ . '/../Fixtures/CredentialCastBypass/Pwr0035FromAfterTable.php'], [
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 18],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 23],
        ]);
    }

    public function testASpreadIsReadByElementOrderAndByName(): void
    {
        $this->analyse([__DIR__ . '/../Fixtures/CredentialCastBypass/Pwr0050SpreadWrites.php'], [
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 13],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 18],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 26],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'insert'), 31],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 36],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 41],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 46],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 51],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'update'), 59],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'incrementEach'), 67],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 75],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 83],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 91],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 99],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 104],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 112],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 117],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 122],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 129],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 137],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 145],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 154],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 162],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 170],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 178],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 187],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 197],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 205],
            [sprintf(self::MESSAGE, 'password', 'App\Models\CredentialCastBypass\User', 'hashed', 'increment'), 213],
        ]);
    }

    // -------------------------------------------------------------- GREEN ---

    public function testModelPathAndNonCredentialWritesAreClean(): void
    {
        $this->analyse([self::CLEAN_WRITES], []);
    }

    public function testASpreadThatCannotReachThePayloadSlotIsClean(): void
    {
        $this->analyse([__DIR__ . '/../Fixtures/CredentialCastBypass/Pwr0050SpreadCleanWrites.php'], []);
    }

    public function testRawTableWritesAreSilentWithTheDefaultEmptyMap(): void
    {
        $this->analyse([self::RAW_TABLE_WRITES], []);
    }

    /**
     * crit round 1, issue 3. A declaring source that cannot be parsed yields the
     * same empty cast set as a model that genuinely declares none, so treating
     * the two alike makes the rule fail OPEN — silently passing every write to a
     * model it can no longer read. Doctrine requires MISSING to be a distinct
     * outcome from FAILED, so this reports under its own identifier.
     *
     * Both directions in ONE fixture: the same write site is silent under a
     * working parser (below) and loud when the model's PHP cannot be read.
     */
    public function testUnreadableModelSourceIsReportedRatherThanSilentlySkipped(): void
    {
        $this->unparsableFileSuffix = 'CredentialCastBypass/Article.php';

        $this->analyse([self::SINGLE_UNCAST_WRITE], [
            [
                sprintf(
                    self::UNREADABLE_MESSAGE,
                    'App\Models\CredentialCastBypass\Article',
                    'App\Models\CredentialCastBypass\Article',
                ),
                18,
            ],
        ]);
    }

    public function testTheSameWriteIsSilentWhenTheModelSourceParses(): void
    {
        $this->analyse([self::SINGLE_UNCAST_WRITE], []);
    }

    /**
     * WR-1462. The fourth outcome, and the one the rule's three fault
     * identifiers did NOT cover: a source that parses FINE and comes back with
     * the method body removed.
     *
     * `@defaultAnalysisParser` is `CachedParser(PathRoutingParser)`, and
     * `PathRoutingParser` sends any file outside the current invocation's
     * analysed set through `CleaningParser`, whose `CleaningVisitor` sets
     * `ClassMethod::$stmts = []`. The return walk then reads a body
     * with no `Return_` in it at all — so the branch that sets
     * `$complete = false` is never REACHED, the map resolves empty with
     * `complete = true`, and the rule concludes the model carries no credential
     * casts. No identifier fires, because from the rule's point of view nothing
     * failed.
     *
     * Measured in three consumers on 2026-09-16: ublgenie was inert under its
     * FULL `composer phpstan` run (four injected violations, `[OK] No errors`);
     * isms and entreezuil were inert under a single-file invocation. A warm
     * PHPStan result cache is enough to produce it in a full run, because the
     * analysed set is then the CHANGED files — which is exactly the PR shape a
     * plaintext-credential write arrives in: the writing file changed, the model
     * did not.
     *
     * `Article` declares no credential cast, so the payload is irrelevant and
     * the site is silent when the body is readable (the test directly above).
     * Stripping it must turn the SAME site loud, because an unreadable map
     * cannot support the claim that the payload is clean.
     */
    public function testACastsBodyStrippedByThePathRoutingParserIsReportedRatherThanReadAsCastless(): void
    {
        $this->bodyStrippedFileSuffix = 'CredentialCastBypass/Article.php';

        $this->analyse([self::SINGLE_UNCAST_WRITE], [
            [
                sprintf(
                    self::INCOMPLETE_MESSAGE,
                    'App\Models\CredentialCastBypass\Article',
                    'App\Models\CredentialCastBypass\Article',
                ),
                18,
            ],
        ]);
    }

    /**
     * A credential column on a stripped model is reported too — under the fault
     * identifier, not under the bypass one. The rule cannot know the column is
     * cast, so claiming the bypass would be a guess; the honest answer is that
     * the map is unreadable, and the consumer's remediation is the same either
     * way.
     *
     * The discrimination this pins: `StrippedCastModel` is stripped and `ApiKey`
     * is not, in ONE run. A fix that reported every model as incomplete, or that
     * kept reading the stripped one as castless, fails this.
     */
    public function testOnlyTheStrippedModelIsReportedWhileASiblingModelStillFiresNormally(): void
    {
        $this->bodyStrippedFileSuffix = 'CredentialCastBypass/StrippedCastModel.php';

        $this->analyse([self::STRIPPED_CAST_WRITES], [
            [
                sprintf(
                    self::INCOMPLETE_MESSAGE,
                    'App\Models\CredentialCastBypass\StrippedCastModel',
                    'App\Models\CredentialCastBypass\StrippedCastModel',
                ),
                23,
            ],
            [
                sprintf(self::MESSAGE, 'secret', 'App\Models\CredentialCastBypass\ApiKey', 'encrypted', 'update'),
                28,
            ],
        ]);
    }

    /**
     * The same two sites with nothing stripped: the credential cast IS read, so
     * the write reports as a bypass rather than as a fault. Together with the
     * test above this pins that the fault identifier is chosen by the READ, not
     * by the model — the same file, the same line, a different outcome.
     */
    public function testBothSitesReportAsBypassesWhenNoSourceIsStripped(): void
    {
        $this->analyse([self::STRIPPED_CAST_WRITES], [
            [
                sprintf(self::MESSAGE, 'passphrase', 'App\Models\CredentialCastBypass\StrippedCastModel', 'encrypted', 'update'),
                23,
            ],
            [
                sprintf(self::MESSAGE, 'secret', 'App\Models\CredentialCastBypass\ApiKey', 'encrypted', 'update'),
                28,
            ],
        ]);
    }

    /**
     * The upstream fact the guard rests on, asserted rather than documented: a
     * `casts()` body comes back EMPTY through `CleaningParser`, and populated
     * through the rich parser, for the same file.
     *
     * If a PHPStan release stopped stripping bodies, the guard would become
     * unreachable and the three tests above would keep passing for the wrong
     * reason. This one says so.
     */
    public function testPhpstanCleaningParserEmptiesACastsMethodBodyThatTheRichParserKeeps(): void
    {
        $model = self::STRIPPED_CAST_MODEL;

        self::assertSame(
            [1],
            $this->castsBodyStatementCounts(self::richParser()->parseFile($model)),
            'The rich parser no longer returns a populated casts() body for this fixture.',
        );

        self::assertSame(
            [0],
            $this->castsBodyStatementCounts($this->cleaningParser()->parseFile($model)),
            'PHPStan CleaningParser no longer empties a casts() body — the stripped-AST guard may now be unreachable.',
        );
    }

    /**
     * Why `analyse()` alone cannot reach the branch above, asserted so nobody
     * deletes the injected parser on the belief that passing only the writing
     * fixture already covers it.
     *
     * `PHPStan\Testing\TestCase.neon` re-points `currentPhpVersionSimpleParser!`
     * at `@currentPhpVersionRichParser`, so inside any `RuleTestCase` the
     * path-routing parser's not-analysed branch returns a rich AST. Production
     * wires that same service to `CleaningParser`. The suite was blind to a
     * fleet-wide fail-open for exactly this reason.
     */
    public function testTheTestContainerReplacesTheCleaningParserSoAnalyseCannotReproduceAStrippedBody(): void
    {
        $routed = self::getContainer()->getService('currentPhpVersionSimpleParser');

        self::assertInstanceOf(
            RichParser::class,
            $routed,
            'The test container no longer overrides currentPhpVersionSimpleParser; analyse() may now reproduce a stripped body directly.',
        );

        self::assertSame(
            [1],
            $this->castsBodyStatementCounts($routed->parseFile(self::STRIPPED_CAST_MODEL)),
            'The overridden not-analysed parser returned a stripped body, which the override exists to prevent.',
        );
    }

    /**
     * WR-1462, second half. `extension.neon` must wire this rule to a parser
     * that does NOT strip bodies, and nothing in the suite proved the rule
     * resolved from the shipped NEON at all before this.
     *
     * Both halves matter: a service name that does not resolve is a
     * `ServiceNotFoundException` in 17 consumer codebases, and a service that
     * resolves to the cached path-routing parser is the fail-open this fix
     * exists to close. So the assertion is on the parser's CLASS, and the rule
     * is then run end to end through the container-resolved instance.
     */
    public function testRuleResolvesFromExtensionNeonWithANonStrippingParser(): void
    {
        $rule = self::getContainer()->getByType(ForbidCredentialCastBypassRule::class);

        $property = (new ReflectionClass($rule))->getProperty('parser');
        $parser = $property->getValue($rule);

        self::assertInstanceOf(
            RichParser::class,
            $parser,
            'extension.neon wires this rule to a parser that routes non-analysed files through CleaningParser, which empties casts() bodies and makes the rule fail OPEN (WR-1462).',
        );

        $this->ruleOverride = $rule;

        $this->analyse([self::SINGLE_UNCAST_WRITE], []);
        $this->analyse([self::STRIPPED_CAST_WRITES], [
            [
                sprintf(self::MESSAGE, 'passphrase', 'App\Models\CredentialCastBypass\StrippedCastModel', 'encrypted', 'update'),
                23,
            ],
            [
                sprintf(self::MESSAGE, 'secret', 'App\Models\CredentialCastBypass\ApiKey', 'encrypted', 'update'),
                28,
            ],
        ]);
    }

    /**
     * `encryptedAttributesOf()` answers from the same resolved map as the write
     * check: every encrypting form, `hashed` left out, a class cast replacing an
     * earlier string cast, and nothing at all when the source cannot be read —
     * the last against the same model read normally, so the empty list is the
     * unreadable branch and not a model that encrypts nothing.
     */
    public function testEncryptedAttributesFollowTheResolvedCastMap(): void
    {
        $namespace = 'App\Models\CredentialCastBypass\Encrypting\\';
        $rule = $this->getRule();

        self::assertInstanceOf(ForbidCredentialCastBypassRule::class, $rule);
        self::assertSame(
            ['plain_secret', 'typed_secret', 'settings', 'history'],
            $rule->encryptedAttributesOf($namespace . 'EveryEncryptingForm'),
        );
        self::assertSame(['kept'], $rule->encryptedAttributesOf($namespace . 'ClassCastOverridesEncrypted'));

        $this->unparsableFileSuffix = 'CredentialCastBypass/EncryptingCastModels.php';
        $unreadable = $this->getRule();

        self::assertInstanceOf(ForbidCredentialCastBypassRule::class, $unreadable);
        self::assertSame([], $unreadable->encryptedAttributesOf($namespace . 'EveryEncryptingForm'));
    }

    /**
     * Load the shipped `extension.neon` so the container-resolution test can
     * pull the rule out with its NEON-configured parser and parameter applied.
     *
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
        ];
    }

    /**
     * The rule's encrypting class casts are exactly the ones Laravel ships: a
     * class added upstream that encrypts on write would otherwise be a column
     * this rule reads as uncast.
     */
    public function testEncryptingCastClassesMatchTheCastsLaravelShips(): void
    {
        $shipped = $this->encryptingCastClassesInLaravel();

        self::assertContains('illuminate\database\eloquent\casts\asencryptedcollection', $shipped);

        $listed = (new ReflectionClass(ForbidCredentialCastBypassRule::class))->getConstant('ENCRYPTING_CAST_CLASSES');

        self::assertIsArray($listed);

        $listed = array_map(mb_strtolower(...), $listed);
        sort($listed);

        self::assertSame($shipped, $listed);
    }

    /**
     * crit round 2, issue 1 — the OTHER direction. `declaredCasts()` requires an
     * array literal; a `casts()` return or `$casts` default that carries none
     * (`return self::CASTS;`) was read as "declares nothing", so the write
     * passed silently. The source is readable, so `modelSourceUnreadable` never
     * fired either: the declaration SHAPE is what cannot be read, and it gets
     * its own identifier because the remediation is different.
     *
     * Reported regardless of payload, like the unreadable-source diagnostic —
     * neither payload below names a credential column, which is the point: with
     * an incomplete map the rule cannot claim the payload is clean.
     */
    public function testCastDeclarationsCarryingNoArrayLiteralAreReportedRatherThanReadAsCastless(): void
    {
        $this->analyse([self::UNINTERPRETABLE_CAST_WRITES], [
            [
                sprintf(
                    self::INCOMPLETE_MESSAGE,
                    'App\Models\CredentialCastBypass\ConstantCastModel',
                    'App\Models\CredentialCastBypass\ConstantCastModel',
                ),
                21,
            ],
            [
                sprintf(
                    self::INCOMPLETE_MESSAGE,
                    'App\Models\CredentialCastBypass\ConstantCastPropertyModel',
                    'App\Models\CredentialCastBypass\ConstantCastPropertyModel',
                ),
                26,
            ],
        ]);
    }

    /**
     * crit round 2, issue 2. `hasClass()` returning false was answered with the
     * same empty cast set as "this table is not mapped", so a typo or a stale
     * rename in `credentialCastTableModels` silently and permanently disarmed
     * the rule for that table — the exact fail-open shape the unreadable-source
     * identifier exists to prevent, arriving through configuration instead of
     * source.
     *
     * The three `users` sites fire; `articles` (unmapped) and the non-literal
     * table argument stay silent, so this also pins that a bad mapping does not
     * spray the diagnostic over tables it was never configured for.
     */
    public function testAMistypedConfiguredModelIsReportedRatherThanTreatedAsUnmapped(): void
    {
        $this->tableModelOverride = ['users' => 'App\Models\CredentialCastBypass\Uzer'];

        $message = sprintf(self::CONFIGURED_MODEL_MISSING_MESSAGE, 'App\Models\CredentialCastBypass\Uzer');

        $this->analyse([self::RAW_TABLE_WRITES], [
            [$message, 18],
            [$message, 23],
            [$message, 28],
            [$message, 33],
            [$message, 63],
        ]);
    }

    // ------------------------------------------------- DECLARATION SHAPES ---

    /**
     * The rule's cast map must equal the one PHP and Laravel would actually
     * build, for every shape a consumer model can declare casts in. Nothing here
     * asserts a hand-written expectation: for each shape the expectation is
     * COMPUTED from PHP — the property default PHP itself resolved
     * (`getDefaultProperties()`, which honours a redeclaration replacing its
     * parent's and a class default replacing a trait's) merged under a real
     * virtual dispatch of `casts()`, in the order
     * `HasAttributes::initializeHasAttributes()` merges them.
     *
     * Why the expectation is computed rather than written: a hand-written one
     * encodes the author's reading of Laravel, which is exactly what was wrong.
     * A merge-every-declaration reading of the ancestry, leaf wins, is wrong on
     * NINE of these shapes — eight inventing a credential cast the model does not
     * have, one calling a readable declaration unreadable — each masked in the
     * older fixtures by a key collision. Resolving the method half by first match
     * over the imported traits is wrong on two OTHERS (a trait `insteadof`, and a
     * discarded `parent::casts()`), which is why shapes refuting both readings are
     * kept: a table that only refutes an abandoned reading measures nothing. A rule
     * that invents a credential cast blocks a consumer's CI on a correct write;
     * on a security rule that spends the gate's authority faster than a missed
     * catch.
     *
     * The `naive` column of the table records what that merge-everything reading
     * would flag. It is never asserted as behaviour — it is the DENOMINATOR: if
     * the two readings stopped disagreeing on most of these rows, this test
     * would be measuring nothing, and the count assertion below fails rather
     * than passing quietly.
     */
    public function testTheRuleAgreesWithPhpsOwnCastResolutionForEveryDeclarationShape(): void
    {
        $rowsExpectingAnError = 0;
        $rowsWhereTheTwoReadingsDisagree = 0;

        foreach (self::CAST_DISPATCH_TABLE as $model => $row) {
            $flagged = array_keys($this->credentialCastsInPayloadOrder($model, $row['payload']));

            if ($flagged !== []) {
                $rowsExpectingAnError++;
            }

            if ($flagged !== array_values(array_intersect($row['payload'], $row['naive']))) {
                $rowsWhereTheTwoReadingsDisagree++;
            }
        }

        self::assertGreaterThanOrEqual(
            8,
            $rowsExpectingAnError,
            'The shape table stopped expecting errors, so a rule reporting nothing at all would pass it.',
        );

        self::assertGreaterThanOrEqual(
            6,
            $rowsWhereTheTwoReadingsDisagree,
            'The shape table no longer distinguishes PHP\'s resolution from a merge-every-declaration reading, so it can no longer catch the defect it exists for.',
        );

        $this->analyse([self::CAST_DISPATCH_WRITES], $this->expectedCastDispatchErrors());
    }

    /**
     * `mergeCasts()` at construct time is an accepted false NEGATIVE: no
     * declaration exists to read, so this write is silent even though the
     * constructed model really does carry the cast. Documented rather than
     * diagnosed, on measured grounds — across the war-room fleet `mergeCasts()`
     * appears in application code exactly once, inside a copy-pasted
     * `newInstance()` override that propagates a map the rule already reads, and
     * `withCasts()` once, on a non-credential column. A diagnostic here would
     * fire on neither a real bypass nor nothing at all: its only fleet target
     * today is a false positive.
     *
     * Pinned so that changing it is a visible decision rather than a drift.
     */
    public function testMergeCastsAtConstructTimeIsAnAcceptedFalseNegative(): void
    {
        $lines = $this->castDispatchWriteLines();

        $reflection = new ReflectionClass(self::DISPATCH_NAMESPACE . self::DOCUMENTED_FALSE_NEGATIVE);

        // The declaration halves the rule CAN read are both empty here, which is
        // why it stays silent — not because the fixture forgot to declare a cast.
        self::assertSame([], $reflection->getDefaultProperties()['casts'] ?? null);
        self::assertSame([], $this->credentialCastsAccordingToPhp($reflection->getName()));
        self::assertArrayHasKey(self::DOCUMENTED_FALSE_NEGATIVE, $lines);

        $this->analyse([self::CAST_DISPATCH_WRITES], $this->expectedCastDispatchErrors());
    }

    /**
     * Every payload slot names a parameter that EXISTS on the Laravel method, at
     * the position the rule reads.
     *
     * The rule addresses a payload by name first and position second, so each
     * slot is two claims about `illuminate/database`: that a parameter of that
     * name exists, and that it sits at that index. A Laravel rename or a
     * reordered signature would break the named lookup silently — the rule would
     * simply stop seeing named payloads, with no error anywhere — and a shifted
     * position would make it read the wrong argument. Neither shows up in any
     * other test here, because the fixtures call these methods positionally with
     * the arguments the rule already expects.
     *
     * Verbs are matched against whichever of the three receiver classes declares
     * them; the increment family exists on more than one, and the parameter names
     * agree, so the first hit is authoritative.
     */
    public function testEveryPayloadSlotMatchesTheLaravelParameterItNames(): void
    {
        $declarers = [QueryBuilder::class, EloquentBuilder::class, Model::class];
        $checked = 0;
        $skipped = [];

        foreach ($this->writeMethodSlots() as $method => $slots) {
            $reflection = null;

            foreach ($declarers as $class) {
                if ((new ReflectionClass($class))->hasMethod($method)) {
                    $reflection = (new ReflectionClass($class))->getMethod($method);

                    break;
                }
            }

            if ($reflection === null) {
                // An absent verb is only acceptable when it is one this package
                // knows postdates its minimum Laravel. Anything else means the
                // rule reads a payload from a method that does not exist.
                self::assertArrayHasKey(
                    $method,
                    self::VERSION_GATED_METHODS,
                    sprintf(
                        'The rule reads payloads from %s(), which no Laravel receiver class declares and which is not listed as version-gated.',
                        $method,
                    ),
                );

                $skipped[] = $method;

                continue;
            }

            $parameters = $reflection->getParameters();

            foreach ($slots as [$name, $position]) {
                self::assertArrayHasKey(
                    $position,
                    $parameters,
                    sprintf('%s() has no parameter at position %d.', $method, $position),
                );
                self::assertSame(
                    $name,
                    $parameters[$position]->getName(),
                    sprintf(
                        '%s() parameter %d is $%s, not $%s — the rule\'s named-argument lookup would silently never match.',
                        $method,
                        $position,
                        $parameters[$position]->getName(),
                        $name,
                    ),
                );
                $checked++;
            }
        }

        // Reconciled, not a floor picked by hand: every slot of every present
        // verb must have been checked. A hand-set minimum is calibrated on
        // whichever Laravel the author happened to run, and silently wrong on
        // the other — which is exactly how this assertion first failed.
        $expected = 0;

        foreach ($this->writeMethodSlots() as $method => $slots) {
            if (!in_array($method, $skipped, true)) {
                $expected += count($slots);
            }
        }

        self::assertGreaterThan(0, $expected, 'The slot map is empty, so this test measures nothing.');
        self::assertSame(
            $expected,
            $checked,
            'Fewer slots were checked than the present verbs declare, so part of the map went unread.',
        );

        // On the NEWEST supported Laravel every verb must be present, so a
        // rename there cannot hide behind the version gate — which is the only
        // thing that would make skipping safe on the older leg.
        if ($this->installedIlluminateMajor() >= 13) {
            self::assertSame(
                [],
                $skipped,
                'These verbs are absent on the newest supported Laravel, so they were renamed or removed rather than merely postdating the minimum.',
            );
        }
    }

    // ---------------------------------------------------------- DENOMINATOR ---

    /**
     * § Null-Result corollary 1 — the green fixtures above report zero both when
     * the rule is correctly silent and when the fixture file is empty, renamed
     * or stopped being parsed. Assert the population the clean assertions are
     * measuring is non-zero, and that the red fixture really does carry a write
     * per flagged line.
     */
    public function testFixturePopulationIsNonZero(): void
    {
        $writeCalls = static function(string $file): int {
            $source = file_get_contents($file);

            self::assertNotFalse($source, sprintf('Fixture %s could not be read.', $file));

            return preg_match_all('/(->|::)(update|insert|insertOrIgnore|insertGetId|upsert|updateOrInsert|updateFrom|insertOrIgnoreReturning|increment|decrement|incrementEach|decrementEach|incrementQuietly|decrementQuietly|incrementEachQuietly|decrementEachQuietly|incrementOrCreate|create|updateOrCreate|save)\(/i', $source);
        };

        self::assertGreaterThanOrEqual(34, $writeCalls(self::BUILDER_WRITES), 'The violating fixture lost write sites.');
        self::assertGreaterThanOrEqual(14, $writeCalls(self::CLEAN_WRITES), 'The clean fixture lost write sites, so its zero proves nothing.');
        self::assertGreaterThanOrEqual(7, $writeCalls(self::RAW_TABLE_WRITES), 'The raw-table fixture lost write sites.');
    }

    /**
     * This rule is the first in the package to resolve a class FQCN to a FILE
     * and parse it, so it is uniquely sensitive to an FQCN declared twice in the
     * fixture corpus: reflection picks one declaration, and which one is
     * classmap-order dependent. Measured — the model fixtures were first written
     * in `App\Models`, where `User` already collided with three other rules'
     * stubs; the suite passed on one installed tree and failed on another purely
     * because `composer update` reordered the classmap.
     *
     * A comment saying "do not collide" would not survive; this does.
     */
    public function testEveryFixtureModelResolvesToThisRuleSOwnFixtureDirectory(): void
    {
        $models = [
            'App\Models\CredentialCastBypass\User',
            'App\Models\CredentialCastBypass\ApiKey',
            'App\Models\CredentialCastBypass\Vault',
            'App\Models\CredentialCastBypass\Article',
            'App\Models\CredentialCastBypass\OverridingVault',
            'App\Models\CredentialCastBypass\NearMissCastModel',
            'App\Models\CredentialCastBypass\AbstractCredentialHolder',
            'App\Models\CredentialCastBypass\TraitCastModel',
            'App\Models\CredentialCastBypass\TraitOverriddenCastModel',
            'App\Models\CredentialCastBypass\HasHashedSecret',
            'App\Models\CredentialCastBypass\HasEncryptedNotesProperty',
            'App\Models\CredentialCastBypass\ComposesHashedSecret',
            'App\Models\CredentialCastBypass\ComposedCastModel',
            'App\Models\CredentialCastBypass\SpreadCastModel',
            'App\Models\CredentialCastBypass\ConstantCastModel',
            'App\Models\CredentialCastBypass\ConstantCastPropertyModel',
            'App\Models\CredentialCastBypass\NestedLiteralCastModel',
            'App\Models\CredentialCastBypass\Pwr0021Household',
            // The shape table's classes share ONE file, so a duplicate FQCN
            // would redirect every row of it at once rather than one model.
            ...array_map(
                static fn(string $shape): string => self::DISPATCH_NAMESPACE . $shape,
                [
                    ...array_keys(self::CAST_DISPATCH_TABLE),
                    self::DOCUMENTED_FALSE_NEGATIVE,
                    'MethodBase',
                    'SilentMiddle',
                    'ForeignCastSource',
                    'PropertyBase',
                    'GrandMethodBase',
                    'MidReplacing',
                    'DeclaresSecretViaMethod',
                    'DeclaresPlainPasswordViaMethod',
                    'DeclaresPlainPasswordViaTraitToBeExcluded',
                    'DeclaresHashedPasswordViaTraitToBeExcluded',
                ],
            ),
        ];

        $reflectionProvider = self::createReflectionProvider();
        $expectedDirectory = realpath(__DIR__ . '/../Fixtures/CredentialCastBypass');

        self::assertNotFalse($expectedDirectory, 'The fixture directory is missing.');

        foreach ($models as $model) {
            self::assertTrue(
                $reflectionProvider->hasClass($model),
                sprintf('Fixture model %s does not resolve at all.', $model),
            );

            self::assertSame(
                $expectedDirectory,
                dirname((string) $reflectionProvider->getClass($model)->getFileName()),
                sprintf(
                    '%s resolves to a file outside this rule\'s fixture directory, so another fixture declares the same FQCN. The rule reads casts from the resolved FILE, so it would silently read the wrong model.',
                    $model,
                ),
            );
        }
    }

    protected function getRule(): Rule
    {
        if ($this->ruleOverride !== null) {
            return $this->ruleOverride;
        }

        $parser = self::getContainer()->getService('defaultAnalysisParser');

        self::assertInstanceOf(Parser::class, $parser);

        if ($this->unparsableFileSuffix !== null) {
            $parser = new ThrowingParser($parser, $this->unparsableFileSuffix);
        }

        if ($this->bodyStrippedFileSuffix !== null) {
            $fresh = self::getContainer()->getService('currentPhpVersionSimpleDirectParser');

            self::assertInstanceOf(Parser::class, $fresh);

            $parser = new BodyStrippingParser(
                $parser,
                $this->bodyStrippedFileSuffix,
                $fresh,
                self::getContainer()->getByType(PhpVersion::class),
            );
        }

        return new ForbidCredentialCastBypassRule(
            self::createReflectionProvider(),
            $parser,
            $this->tableModelOverride ?? [],
        );
    }

    /**
     * The `casts()` body statement count for every `casts()` declaration among
     * parsed statements, in source order — the discriminator between a rich
     * parse and a cleaned one.
     *
     * @param array<Node> $nodes
     *
     * @return list<int>
     */
    private function castsBodyStatementCounts(array $nodes): array
    {
        $counts = [];

        foreach ($nodes as $node) {
            if ($node instanceof ClassMethod && $node->name->toString() === 'casts') {
                $counts[] = $node->stmts === null ? -1 : count($node->stmts);
            }

            foreach ($node->getSubNodeNames() as $subNodeName) {
                $subNode = $node->{$subNodeName};

                foreach (is_array($subNode) ? $subNode : [$subNode] as $candidate) {
                    if (!$candidate instanceof Node) {
                        continue;
                    }

                    foreach ($this->castsBodyStatementCounts([$candidate]) as $count) {
                        $counts[] = $count;
                    }
                }
            }
        }

        return $counts;
    }

    /**
     * PHPStan's real `CleaningParser` over a FRESH parser — never the container's
     * cached one, whose nodes `CleaningVisitor` would empty in place.
     */
    private function cleaningParser(): Parser
    {
        $fresh = self::getContainer()->getService('currentPhpVersionSimpleDirectParser');

        self::assertInstanceOf(Parser::class, $fresh);

        return new CleaningParser($fresh, self::getContainer()->getByType(PhpVersion::class));
    }

    private static function richParser(): Parser
    {
        $parser = self::getContainer()->getService('currentPhpVersionRichParser');

        self::assertInstanceOf(Parser::class, $parser);

        return $parser;
    }

    /**
     * The major version of the installed `illuminate/database`.
     *
     * Read from Composer rather than from a class-existence probe, because the
     * question here is "which Laravel is this?" and answering it by looking for
     * one of the methods under test would make the guard argue with itself.
     */
    private function installedIlluminateMajor(): int
    {
        $version = InstalledVersions::getVersion('illuminate/database');

        self::assertIsString($version, 'illuminate/database is not installed, so the signature check is measuring nothing.');

        return (int) $version;
    }

    /**
     * The rule's own payload-slot map, read off the rule rather than restated —
     * a copy here would drift and this test would then verify the copy.
     *
     * @return array<string, list<array{0: string, 1: int}>>
     */
    private function writeMethodSlots(): array
    {
        $slots = (new ReflectionClass(ForbidCredentialCastBypassRule::class))->getConstant('WRITE_METHODS');

        self::assertIsArray($slots);

        return $slots;
    }

    /**
     * PHP's own answer for one model, as `column => cast`, restricted to the
     * credential casts. Built the way Laravel builds it — property default
     * first, a real dispatch of `casts()` second — and deliberately NOT by
     * asking the rule.
     *
     * `newInstanceWithoutConstructor()` because a constructed Eloquent model
     * boots its traits, which needs a container this suite does not have; the
     * `casts()` body of a fixture model touches no state.
     *
     * @return array<string, string>
     */
    private function credentialCastsAccordingToPhp(string $fqcn): array
    {
        $reflection = new ReflectionClass($fqcn);

        $property = $reflection->getDefaultProperties()['casts'] ?? [];

        self::assertIsArray($property);

        $dispatched = $reflection->getMethod('casts')->invoke($reflection->newInstanceWithoutConstructor());

        self::assertIsArray($dispatched);

        $credentialCasts = [];

        $encryptingClasses = $this->encryptingCastClassesInLaravel();

        foreach (array_merge($property, $dispatched) as $column => $cast) {
            if (!is_string($column) || !is_string($cast)) {
                continue;
            }

            // Laravel's own `parseCasterClass()`: the caster is what precedes
            // the first colon, and `class_exists()` ignores a leading
            // backslash and case.
            $castType = explode(':', $cast, 2)[0];

            if (
                $castType === 'hashed'
                || $castType === 'encrypted'
                || in_array(mb_strtolower(mb_ltrim($castType, '\\')), $encryptingClasses, true)
            ) {
                $credentialCasts[$column] = $cast;
            }
        }

        return $credentialCasts;
    }

    /**
     * The Eloquent class casts whose caster ENCRYPTS on write, read off the
     * installed `illuminate/database` rather than listed, lower-cased: every
     * `Eloquent/Casts` class whose source calls `Crypt::encryptString(`.
     *
     * @return list<string>
     */
    private function encryptingCastClassesInLaravel(): array
    {
        $installPath = InstalledVersions::getInstallPath('illuminate/database');

        self::assertIsString($installPath);

        $files = glob($installPath . '/Eloquent/Casts/*.php');

        self::assertIsArray($files);
        self::assertNotSame([], $files, 'No Eloquent cast classes found — the scan is reading the wrong directory.');

        $classes = [];

        foreach ($files as $file) {
            $source = file_get_contents($file);

            self::assertIsString($source);

            if (str_contains($source, 'Crypt::encryptString(')) {
                $classes[] = mb_strtolower('Illuminate\Database\Eloquent\Casts\\' . basename($file, '.php'));
            }
        }

        sort($classes);

        return $classes;
    }

    /**
     * `short model name => line` for every write site in the shape fixture,
     * reconciled against the table so a pattern that silently stops matching
     * cannot shrink the population instead of failing.
     *
     * @return array<string, int>
     */
    private function castDispatchWriteLines(): array
    {
        $source = file_get_contents(self::CAST_DISPATCH_WRITES);

        self::assertNotFalse($source, 'The shape write fixture could not be read.');

        $lines = [];

        foreach (explode("\n", $source) as $index => $line) {
            if (preg_match('/^\s+([A-Za-z]+)::query\(\)->update\(/', $line, $matches) === 1) {
                $lines[$matches[1]] = $index + 1;
            }
        }

        self::assertSame(
            [...array_keys(self::CAST_DISPATCH_TABLE), self::DOCUMENTED_FALSE_NEGATIVE],
            array_keys($lines),
            'The shape fixture and the shape table have drifted apart — every write site must have a table row, in order, and the only site without one is the documented false negative.',
        );

        return $lines;
    }

    /**
     * The credential casts PHP resolves for one shape, restricted to the
     * columns its write payload names and ordered the way the rule walks that
     * payload — which is the order it emits errors within one line.
     *
     * @param list<string> $payload
     *
     * @return array<string, string>
     */
    private function credentialCastsInPayloadOrder(string $model, array $payload): array
    {
        $truth = $this->credentialCastsAccordingToPhp(self::DISPATCH_NAMESPACE . $model);
        $flagged = [];

        foreach ($payload as $column) {
            if (array_key_exists($column, $truth)) {
                $flagged[$column] = $truth[$column];
            }
        }

        return $flagged;
    }

    /**
     * @return list<array{0: string, 1: int}>
     */
    private function expectedCastDispatchErrors(): array
    {
        $lines = $this->castDispatchWriteLines();
        $expected = [];

        foreach (self::CAST_DISPATCH_TABLE as $model => $row) {
            foreach ($this->credentialCastsInPayloadOrder($model, $row['payload']) as $column => $cast) {
                $expected[] = [
                    sprintf(self::MESSAGE, $column, self::DISPATCH_NAMESPACE . $model, $cast, 'update'),
                    $lines[$model],
                ];
            }
        }

        return $expected;
    }
}
