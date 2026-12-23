<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use InvalidArgumentException;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidSentinelFallbackOnNarrowingHelperRule;

use function sprintf;

/**
 * @extends RuleTestCase<ForbidSentinelFallbackOnNarrowingHelperRule>
 */
final class ForbidSentinelFallbackOnNarrowingHelperRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'Narrowing helper %s() returns null for unreadable input; the `%s %s` fallback hides that failure '
        . 'by turning it into a plausible value that gets persisted or unlocks a branch. '
        . 'Skip the write, fail closed, or handle null explicitly (`?? null` preserves the failure signal).';

    private const string STUBS = __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/_stubs.php';

    private const string READER_TEXT = 'App\Support\LeafReader::text';

    /**
     * Override hook: when set, `getRule()` returns this instance instead of the
     * default. Lets a single test reconfigure `narrowingHelperNamespacePrefixes`
     * or pull the rule out of the NEON-configured container.
     */
    private ?Rule $ruleOverride = null;

    public function testFlagsEmptyStringFallbackOnMethodCall(): void
    {
        // The tc-api #360 shape — `?? ''` on a nullable-scalar boundary helper.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/MethodCallCoalesceEmptyString.php'],
            [[sprintf(self::MESSAGE, self::READER_TEXT, '??', "''"), 19]],
        );
    }

    public function testFlagsZeroFallbackOnMethodCall(): void
    {
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/MethodCallCoalesceZero.php'],
            [[sprintf(self::MESSAGE, 'App\Support\LeafReader::number', '??', '0'), 18]],
        );
    }

    public function testFlagsShortTernaryFallback(): void
    {
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/ShortTernaryUnknown.php'],
            [[sprintf(self::MESSAGE, self::READER_TEXT, '?:', "'unknown'"), 18]],
        );
    }

    public function testFlagsStaticCallFallback(): void
    {
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/StaticCallCoalesce.php'],
            [[sprintf(self::MESSAGE, 'App\Support\LeafReader::staticText', '??', "''"), 14]],
        );
    }

    public function testFlagsNullsafeCallOnNullableReceiver(): void
    {
        // `$this->reader?->text($leaf) ?? ''` — pins the NullsafeMethodCall arm
        // as live. PHPStan analyses the left operand of `??` in isset-ish
        // context, so the nullable receiver is already narrowed to the bare
        // class and the method resolves.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/NullsafeCallCoalesce.php'],
            [[sprintf(self::MESSAGE, self::READER_TEXT, '??', "''"), 21]],
        );
    }

    public function testFlagsPlainFirstPartyFunctionFallback(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/PlainFunctionCoalesce.php'],
            [[sprintf(self::MESSAGE, 'App\Support\leafText', '??', "''"), 24]],
        );
    }

    public function testFlagsClassConstantEmptyArrayAndBooleanSentinels(): void
    {
        // The non-string sentinel shapes: a class constant, `[]`, and `false`.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/SentinelShapes.php'],
            [
                // PHPStan resolves the `Name` node, so the constant renders
                // fully qualified even though the source writes `LeafReader::`.
                [sprintf(self::MESSAGE, self::READER_TEXT, '??', 'App\Support\LeafReader::UNKNOWN'), 18],
                [sprintf(self::MESSAGE, 'App\Support\LeafReader::scalar', '??', '[]'), 27],
                [sprintf(self::MESSAGE, 'App\Support\LeafReader::flag', '??', 'false'), 33],
            ],
        );
    }

    public function testFlagsBareGlobalConstantSentinel(): void
    {
        // A namespaced `const` fetched unqualified renders as written.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/GlobalConstantSentinel.php'],
            [[sprintf(self::MESSAGE, self::READER_TEXT, '??', 'LEAF_DEFAULT'), 20]],
        );
    }

    public function testFlagsHelperWithUntypedParameter(): void
    {
        // An untyped parameter resolves to `mixed` — the same boundary tell.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/UntypedParameterHelper.php'],
            [[sprintf(self::MESSAGE, 'App\Support\LeafReader::raw', '??', "''"), 18]],
        );
    }

    public function testFlagsUnionReceiverWhoseFirstBranchIsForeign(): void
    {
        // `ForeignReader|LeafReader`: a merged union reflection reports the
        // FIRST branch's declaring class, which would hide the App helper.
        // The all-foreign union in the same fixture stays silent.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/UnionReceiverForeignFirst.php'],
            [[sprintf(self::MESSAGE, self::READER_TEXT, '??', "''"), 17]],
        );
    }

    public function testIgnoresFalseReturnedByAReaderThatRefusesWithFalse(): void
    {
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/TypedRefusalFallback.php'],
            [
                [sprintf(self::MESSAGE, 'App\Support\LeafReader::number', '??', '0'), 22],
                [sprintf(self::MESSAGE, 'App\Support\LeafReader::number', '??', 'false'), 28],
                [sprintf(self::MESSAGE, 'App\Support\LeafReader::number', '??', 'false'), 36],
                [sprintf(self::MESSAGE, 'App\Support\LeafReader::number', '??', 'false'), 43],
                [sprintf(self::MESSAGE, 'App\Support\LeafReader::number', '??', 'false'), 50],
                [sprintf(self::MESSAGE, 'App\Support\LeafReader::number', '??', 'false'), 55],
                [sprintf(self::MESSAGE, 'App\Support\LeafReader::number', '??', 'false'), 66],
            ],
        );
    }

    public function testIgnoresNullValuedConstantFallback(): void
    {
        // A constant whose value is null is `?? null` by name — it preserves
        // the failure signal, class constant and global constant alike.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/NullValuedConstantFallback.php'],
            [],
        );
    }

    public function testIgnoresNullFallback(): void
    {
        // `?? null` preserves the failure signal — the remediation, not the violation.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/NullFallback.php'],
            [],
        );
    }

    public function testIgnoresHelperWithoutMixedParameter(): void
    {
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/NarrowedParameterHelper.php'],
            [],
        );
    }

    public function testIgnoresHelperWhoseOnlyMixedParameterIsOptional(): void
    {
        // `get(string $key, mixed $default = null): ?string` — a lookup helper.
        // Its `mixed` is the CALLER's default flowing in, not unvalidated
        // external data, so `?? ''` on it is idiomatic and must stay silent.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/OptionalMixedDefaultHelper.php'],
            [],
        );
    }

    public function testIgnoresHelperWithNonNullableReturn(): void
    {
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/NonNullableReturnHelper.php'],
            [],
        );
    }

    public function testIgnoresHelperWithNonScalarNullableReturn(): void
    {
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/NonScalarReturnHelper.php'],
            [],
        );
    }

    public function testIgnoresVendorFunction(): void
    {
        // `filter_var(...) ?? ''` — a builtin is outside the first-party namespaces.
        $this->analyse(
            [__DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/VendorFunctionFallback.php'],
            [],
        );
    }

    public function testIgnoresPlainPropertyAndArrayAccessFallback(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/PlainAccessFallback.php'],
            [],
        );
    }

    public function testIgnoresNonLiteralFallback(): void
    {
        // A variable / call fallback is deliberately left alone (FP-prone half).
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/NonLiteralFallback.php'],
            [],
        );
    }

    public function testIgnoresHelperOutsideConfiguredNamespace(): void
    {
        // `Application\Support` must not match the `App\` default — the prefix
        // comparison is namespace-boundary aware, not a bare string prefix.
        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/ForeignNamespaceHelper.php'],
            [],
        );
    }

    public function testFlagsHelperInAdditionallyConfiguredNamespace(): void
    {
        // Same fixture, prefixes reconfigured — pins that the namespace gate is
        // the only thing keeping it silent above.
        $this->ruleOverride = new ForbidSentinelFallbackOnNarrowingHelperRule(
            $this->createReflectionProvider(),
            ['Application\Support'],
        );

        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/ForeignNamespaceHelper.php'],
            [[sprintf(self::MESSAGE, 'Application\Support\ImposterReader::text', '??', "''"), 19]],
        );
    }

    public function testConfiguredNamespaceIsComparedCaseFolded(): void
    {
        // PHP resolves namespace names case-insensitively.
        $this->ruleOverride = new ForbidSentinelFallbackOnNarrowingHelperRule(
            $this->createReflectionProvider(),
            ['application\SUPPORT'],
        );

        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/ForeignNamespaceHelper.php'],
            [[sprintf(self::MESSAGE, 'Application\Support\ImposterReader::text', '??', "''"), 19]],
        );
    }

    public function testIgnoresAHelperListedAsNullMeansAbsent(): void
    {
        // Leading backslash and case are PHP's own spelling freedom for a name.
        $this->ruleOverride = new ForbidSentinelFallbackOnNarrowingHelperRule(
            $this->createReflectionProvider(),
            ['App'],
            ['App\Support\LeafReader::staticText', '\app\support\leafreader::TEXT'],
        );

        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/NullMeansAbsentHelper.php'],
            [[sprintf(self::MESSAGE, 'App\Support\LeafReader::number', '??', '0'), 27]],
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedHelperSignatures(): iterable
    {
        yield 'single colon' => ['App\Support\LeafReader:text'];
        yield 'no method' => ['App\Support\LeafReader'];
        yield 'function name' => ['App\Support\text'];
        yield 'trailing space' => ['App\Support\LeafReader::text '];
        yield 'two separators' => ['App\Support\LeafReader::text::extra'];
    }

    #[DataProvider('malformedHelperSignatures')]
    public function testAMalformedNullMeansAbsentEntryStopsAnalysis(string $signature): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            "narrowingHelperNullMeansAbsent entry '" . $signature . "' is not a `FQCN::method` signature",
        );

        new ForbidSentinelFallbackOnNarrowingHelperRule(
            $this->createReflectionProvider(),
            ['App'],
            ['App\Support\LeafReader::staticText', $signature],
        );
    }

    public function testRuleResolvesFromExtensionNeonAndFires(): void
    {
        // Container-resolved: exercises the SHIPPED
        // `narrowingHelperNamespacePrefixes` default and its `%param%` wiring,
        // not the PHP constructor default. A NEON quoting regression silently
        // no-ops the rule while every direct-instantiation test stays green;
        // this is the only gate that catches it.
        $this->ruleOverride = self::getContainer()->getByType(ForbidSentinelFallbackOnNarrowingHelperRule::class);

        $this->analyse(
            [self::STUBS, __DIR__ . '/../Fixtures/SentinelFallbackOnNarrowingHelper/MethodCallCoalesceEmptyString.php'],
            [[sprintf(self::MESSAGE, self::READER_TEXT, '??', "''"), 19]],
        );
    }

    /**
     * Load the shipped extension.neon so testRuleResolvesFromExtensionNeonAndFires
     * can pull the rule out of the container with its NEON-configured
     * `narrowingHelperNamespacePrefixes` parameter applied.
     *
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
        ];
    }

    protected function getRule(): Rule
    {
        return $this->ruleOverride ?? new ForbidSentinelFallbackOnNarrowingHelperRule($this->createReflectionProvider());
    }
}
