<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use InvalidArgumentException;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\EnforceResourceDataValidatorOptInRule;

/**
 * @extends RuleTestCase<EnforceResourceDataValidatorOptInRule>
 */
final class EnforceResourceDataValidatorOptInRuleTest extends RuleTestCase
{
    /**
     * Override hook: when set, `getRule()` returns this instance instead of
     * the default. Lets a single test reconfigure the base FQCN parameter.
     */
    private ?Rule $ruleOverride = null;

    public function testViolatorWithEagerLoadCountIsFlagged(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/ViolatorResource.php',
            ],
            [
                [
                    'App\Http\Resources\ViolatorResource declares EAGER_LOAD_COUNT but does not call validateRelationsLoaded(), so an aggregate whose relation was not eager-loaded reads as 0 or null instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any aggregate is read.',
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
                    'App\Http\Resources\ViolatorBothConstantsResource declares EAGER_LOAD_COUNT, EAGER_LOAD_SUM but does not call validateRelationsLoaded(), so an aggregate whose relation was not eager-loaded reads as 0 or null instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any aggregate is read.',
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
        $this->ruleOverride = new EnforceResourceDataValidatorOptInRule(
            $this->createReflectionProvider(),
            'App\Unrelated\ResourceData',
        );

        $this->analyse(
            [__DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/UnrelatedShortNameCollision.php'],
            [
                [
                    'App\Unrelated\UnrelatedShortNameCollision declares EAGER_LOAD_COUNT but does not call validateRelationsLoaded(), so an aggregate whose relation was not eager-loaded reads as 0 or null instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any aggregate is read.',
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

        $this->analyse(
            [
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php',
                __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/ViolatorResource.php',
            ],
            [
                [
                    'App\Http\Resources\ViolatorResource declares EAGER_LOAD_COUNT but does not call validateRelationsLoaded(), so an aggregate whose relation was not eager-loaded reads as 0 or null instead of failing (ADR-0009). Call self::validateRelationsLoaded($model) in the method that builds the resource from the model, before any aggregate is read.',
                    9,
                ],
            ],
        );
    }

    public function testDefaultBaseClassAbsentFromTreeIsNoOp(): void
    {
        $reflectionProvider = $this->createStub(ReflectionProvider::class);
        $reflectionProvider->method('hasClass')->willReturn(false);
        $this->ruleOverride = new EnforceResourceDataValidatorOptInRule($reflectionProvider);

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

        new EnforceResourceDataValidatorOptInRule($reflectionProvider, 'App\Http\Resources\ResourceData');
    }

    public function testTheShippedParameterLeavesATreeWithoutTheDefaultSilent(): void
    {
        $reflectionProvider = $this->createStub(ReflectionProvider::class);
        $reflectionProvider->method('hasClass')->willReturn(false);
        $this->ruleOverride = new EnforceResourceDataValidatorOptInRule($reflectionProvider, self::getContainer()->getParameter('resourceDataBaseClass'));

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

        new EnforceResourceDataValidatorOptInRule($this->createReflectionProvider(), 'App\Absent\NonExistentResourceDataBase');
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

    protected function getRule(): Rule
    {
        return $this->ruleOverride ?? new EnforceResourceDataValidatorOptInRule($this->createReflectionProvider());
    }
}
