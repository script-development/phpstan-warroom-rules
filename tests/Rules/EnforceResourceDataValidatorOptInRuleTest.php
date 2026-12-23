<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use InvalidArgumentException;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Collectors\ResourceDataValidatorCollector;
use ScriptDevelopment\PhpstanWarroomRules\Rules\EnforceResourceDataValidatorOptInRule;

use function sprintf;

/**
 * @extends RuleTestCase<EnforceResourceDataValidatorOptInRule>
 */
final class EnforceResourceDataValidatorOptInRuleTest extends RuleTestCase
{
    private ?Rule $ruleOverride = null;

    /**
     * Override hook: when set, `getCollectors()` returns this instance instead
     * of the default. Lets a single test reconfigure the base FQCN parameter.
     */
    private ?ResourceDataValidatorCollector $collectorOverride = null;

    public function testViolatorWithEagerLoadCountIsFlagged(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/ViolatorResource.php',
            ],
            [
                [
                    'App\Http\Resources\ViolatorResource declares EAGER_LOAD_COUNT but does not call validateRelationsLoaded(), so a relation the caller did not eager-load is lazy-loaded once per row, and a missing aggregate reads as 0 or null, instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any relation or aggregate is read.',
                    9,
                ],
            ],
        );
    }

    public function testViolatorWithBothConstantsIsFlaggedWithCommaSeparatedNames(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/ViolatorBothConstantsResource.php',
            ],
            [
                [
                    'App\Http\Resources\ViolatorBothConstantsResource declares EAGER_LOAD_COUNT, EAGER_LOAD_SUM but does not call validateRelationsLoaded(), so a relation the caller did not eager-load is lazy-loaded once per row, and a missing aggregate reads as 0 or null, instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any relation or aggregate is read.',
                    9,
                ],
            ],
        );
    }

    public function testCompliantSelfCallIsNotFlagged(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/CompliantSelfCallResource.php',
            ],
            [],
        );
    }

    public function testCompliantStaticCallIsNotFlagged(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/CompliantStaticCallResource.php',
            ],
            [],
        );
    }

    public function testCompliantInstanceCallIsNotFlagged(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/CompliantInstanceCallResource.php',
            ],
            [],
        );
    }

    public function testNonTargetResourceWithoutAggregateConstantsIsOutOfScope(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/NonTargetResource.php',
            ],
            [],
        );
    }

    public function testEmptyConstResourceIsNotFlagged(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/EmptyConstResource.php',
            ],
            [],
        );
    }

    public function testUnrelatedShortNameCollisionIsNotFlaggedUnderDefaultBase(): void
    {
        // The class extends `App\Unrelated\ResourceData`, not the configured
        // default base `App\Http\Resources\ResourceData`. Short-name collision
        // must NOT match — verifying the rule's FQCN-based inheritance gate
        // (vs short-name string match).
        $this->analyse(
            [__DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/UnrelatedShortNameCollision.php'],
            [],
        );
    }

    public function testCustomBaseClassParameterMatchesAlternativeFqcn(): void
    {
        // Re-run the same fixture with the parameter overridden to point at
        // the alternative base FQCN — must now fire. Proves the
        // `resourceDataBaseClass` parameter is honored end-to-end.
        $this->collectorOverride = new ResourceDataValidatorCollector(
            $this->createReflectionProvider(),
            'App\Unrelated\ResourceData',
        );

        $this->analyse(
            [__DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/UnrelatedShortNameCollision.php'],
            [
                [
                    'App\Unrelated\UnrelatedShortNameCollision declares EAGER_LOAD_COUNT but does not call validateRelationsLoaded(), so a relation the caller did not eager-load is lazy-loaded once per row, and a missing aggregate reads as 0 or null, instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any relation or aggregate is read.',
                    12,
                ],
            ],
        );
    }

    public function testRuleResolvesFromExtensionNeonAndFires(): void
    {
        // End-to-end pin on the extension.neon registration path consumers
        // actually use: resolve the rule from the PHPStan container so the
        // shipped `resourceDataBaseClass` default and the
        // `%resourceDataBaseClass%` argument wiring are exercised — NOT the PHP
        // constructor default. The shipped default carried a NEON
        // double-backslash quoting defect that silently no-op'd this rule for
        // every default consumer since PR #20; this gate catches it.
        $this->ruleOverride = self::getContainer()->getByType(EnforceResourceDataValidatorOptInRule::class);
        $this->collectorOverride = self::getContainer()->getByType(ResourceDataValidatorCollector::class);

        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/ViolatorResource.php',
            ],
            [
                [
                    'App\Http\Resources\ViolatorResource declares EAGER_LOAD_COUNT but does not call validateRelationsLoaded(), so a relation the caller did not eager-load is lazy-loaded once per row, and a missing aggregate reads as 0 or null, instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any relation or aggregate is read.',
                    9,
                ],
            ],
        );
    }

    public function testDefaultBaseClassAbsentFromTreeIsNoOp(): void
    {
        $reflectionProvider = $this->createStub(ReflectionProvider::class);
        $reflectionProvider->method('hasClass')->willReturn(false);
        $this->collectorOverride = new ResourceDataValidatorCollector($reflectionProvider);

        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/ViolatorResource.php',
            ],
            [],
        );
    }

    public function testTheDefaultNamedExplicitlyOnATreeWithoutItStopsAnalysis(): void
    {
        $reflectionProvider = $this->createStub(ReflectionProvider::class);
        $reflectionProvider->method('hasClass')->willReturn(false);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("resourceDataBaseClass 'App\\Http\\Resources\\ResourceData' names no class.");

        new ResourceDataValidatorCollector($reflectionProvider, 'App\Http\Resources\ResourceData');
    }

    public function testTheShippedParameterLeavesATreeWithoutTheDefaultSilent(): void
    {
        $reflectionProvider = $this->createStub(ReflectionProvider::class);
        $reflectionProvider->method('hasClass')->willReturn(false);
        $this->collectorOverride = new ResourceDataValidatorCollector($reflectionProvider, self::getContainer()->getParameter('resourceDataBaseClass'));

        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/ViolatorResource.php',
            ],
            [],
        );
    }

    public function testAConfiguredBaseClassThatDoesNotExistStopsAnalysis(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("resourceDataBaseClass 'App\\Absent\\NonExistentResourceDataBase' names no class.");

        new ResourceDataValidatorCollector($this->createReflectionProvider(), 'App\Absent\NonExistentResourceDataBase');
    }

    /**
     * Load the shipped extension.neon so testRuleResolvesFromExtensionNeonAndFires
     * can pull the rule out of the container with its NEON-configured
     * `resourceDataBaseClass` parameter applied.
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
     * WR-1291. PHP dispatches method names case-insensitively, so an upper- or
     * mixed-case call is read as its lower-case spelling.
     */
    public function testReadsAMethodNameRegardlessOfCase(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/CaseFolding/Controllers.php',
            ],
            [],
        );
    }

    public function testEagerLoadWithoutValidatorIsFlagged(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataLoadsRelations/EagerLoadWithoutValidator.php',
            ],
            [
                [
                    'App\Http\Resources\EagerLoadWithoutValidator declares EAGER_LOAD, EAGER_LOAD_COUNT but does not call validateRelationsLoaded(), so a relation the caller did not eager-load is lazy-loaded once per row, and a missing aggregate reads as 0 or null, instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any relation or aggregate is read.',
                    9,
                ],
            ],
        );
    }

    public function testEagerLoadWithValidatorOrEmptyIsNotFlagged(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataLoadsRelations/EagerLoadWithValidator.php',
            ],
            [],
        );
    }

    public function testAnAncestorsFinalMethodThatCallsTheValidatorCoversItsSubclasses(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/AncestorLayers.php',
            ],
            [
                [self::message('App\Http\Resources\Layers\BehindAnOverridableLayer', 'EAGER_LOAD'), 35],
                [self::message('App\Http\Resources\Layers\BehindAFinalLayerThatNeverValidates', 'EAGER_LOAD'), 50],
                [self::message('App\Http\Resources\Layers\BehindAFinalHelperLayer', 'EAGER_LOAD'), 68],
                [self::message('App\Http\Resources\Layers\BehindAClosureOnlyLayer', 'EAGER_LOAD'), 98],
            ],
        );
    }

    public function testABaseWhoseFinalFromCallsAPrivateValidatorCoversItsSubclasses(): void
    {
        $this->collectorOverride = new ResourceDataValidatorCollector(
            $this->createReflectionProvider(),
            'App\Http\Resources\Sealed\SealedResourceData',
        );

        $this->analyse([__DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/SealedBase.php'], []);
    }

    public function testAnAncestorAboveTheConfiguredBaseDoesNotCount(): void
    {
        $this->collectorOverride = new ResourceDataValidatorCollector(
            $this->createReflectionProvider(),
            'App\Http\Resources\Sealed\BaseBelowTheValidator',
        );

        $this->analyse(
            [__DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/SealedBase.php'],
            [
                [self::message('App\Http\Resources\Sealed\BelowAConfiguredBase', 'EAGER_LOAD'), 28],
            ],
        );
    }

    public function testTheReportNamesTheSubclasssFile(): void
    {
        $errors = $this->gatherAnalyserErrors([
            __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/ViolatorResource.php',
            __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
        ]);

        self::assertCount(1, $errors);
        self::assertSame(realpath(__DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/ViolatorResource.php'), $errors[0]->getFilePath());
    }

    public function testABaseOutsideTheAnalysedFilesIsNotRead(): void
    {
        $this->collectorOverride = new ResourceDataValidatorCollector(
            $this->createReflectionProvider(),
            'App\Http\Resources\Sealed\SealedResourceData',
        );

        $this->analyse(
            [__DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/SealedSubclassAlone.php'],
            [
                [self::message('App\Http\Resources\Sealed\SealedSubclassAlone', 'EAGER_LOAD_COUNT'), 7],
            ],
        );
    }

    protected function getRule(): Rule
    {
        return $this->ruleOverride ?? new EnforceResourceDataValidatorOptInRule;
    }

    protected function getCollectors(): array
    {
        return [$this->collectorOverride ?? new ResourceDataValidatorCollector($this->createReflectionProvider())];
    }

    private static function message(string $class, string $constants): string
    {
        return sprintf('%s declares %s but does not call validateRelationsLoaded(), so a relation the caller did not eager-load is lazy-loaded once per row, and a missing aggregate reads as 0 or null, instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any relation or aggregate is read.', $class, $constants);
    }
}
