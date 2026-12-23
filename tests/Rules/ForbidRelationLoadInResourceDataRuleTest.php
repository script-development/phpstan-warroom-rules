<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use InvalidArgumentException;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidRelationLoadInResourceDataRule;

use function sprintf;

/**
 * @extends RuleTestCase<ForbidRelationLoadInResourceDataRule>
 */
final class ForbidRelationLoadInResourceDataRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/ResourceDataLoadsRelations/';

    private const string BASE_STUBS = __DIR__ . '/../Fixtures/ResourceDataValidatorOptIn/_stubs.php';

    private ?Rule $ruleOverride = null;

    public function testFlagsEveryLoadOnAModelOrCollection(): void
    {
        $this->analyse([self::BASE_STUBS, self::FIXTURES . 'LoadsItself.php'], $this->loadsItselfErrors());
    }

    public function testFlagsAUnionWithAModelOrCollectionMember(): void
    {
        $this->analyse(
            [self::BASE_STUBS, self::FIXTURES . 'LoadsThroughAUnion.php'],
            [
                [$this->message('App\Http\Resources\LoadsThroughAUnion', 'load'), 20],
                [$this->message('App\Http\Resources\LoadsThroughAUnion', 'load'), 21],
            ],
        );
    }

    public function testIgnoresReadsAndLoadsOnOtherTypes(): void
    {
        $this->analyse([self::BASE_STUBS, self::FIXTURES . 'ReadsLoadedRelations.php'], []);
    }

    public function testIgnoresAClassOutsideResourceData(): void
    {
        $this->analyse([self::FIXTURES . 'LoadsOutsideResources.php'], []);
    }

    public function testReadsTheConfiguredBaseAndLeavesTheBaseItselfOut(): void
    {
        $this->ruleOverride = new ForbidRelationLoadInResourceDataRule(
            $this->createReflectionProvider(),
            'App\Http\Resources\Custom\LoadsCustomBase',
        );

        $this->analyse(
            [self::FIXTURES . '_stubs.php', self::FIXTURES . 'LoadsUnderACustomBase.php'],
            [[$this->message('App\Http\Resources\Custom\LoadsUnderACustomBase', 'loadMissing'), 11]],
        );
    }

    public function testTheShippedParameterLeavesATreeWithoutTheDefaultSilent(): void
    {
        $reflectionProvider = $this->createStub(ReflectionProvider::class);
        $reflectionProvider->method('hasClass')->willReturn(false);
        $this->ruleOverride = new ForbidRelationLoadInResourceDataRule($reflectionProvider, self::getContainer()->getParameter('resourceDataBaseClass'));

        $this->analyse([self::BASE_STUBS, self::FIXTURES . 'LoadsItself.php'], []);
    }

    public function testTheDefaultNamedExplicitlyOnATreeWithoutItStopsAnalysis(): void
    {
        $reflectionProvider = $this->createStub(ReflectionProvider::class);
        $reflectionProvider->method('hasClass')->willReturn(false);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("resourceDataBaseClass 'App\\Http\\Resources\\ResourceData' names no class.");

        new ForbidRelationLoadInResourceDataRule($reflectionProvider, 'App\Http\Resources\ResourceData');
    }

    public function testAConfiguredBaseClassThatDoesNotExistStopsAnalysis(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("resourceDataBaseClass 'App\\Absent\\NonExistentResourceDataBase' names no class.");

        new ForbidRelationLoadInResourceDataRule($this->createReflectionProvider(), 'App\Absent\NonExistentResourceDataBase');
    }

    public function testRuleResolvesFromExtensionNeonAndFires(): void
    {
        $this->ruleOverride = self::getContainer()->getByType(ForbidRelationLoadInResourceDataRule::class);

        $this->analyse([self::BASE_STUBS, self::FIXTURES . 'LoadsItself.php'], $this->loadsItselfErrors());
    }

    /**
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
        return $this->ruleOverride ?? new ForbidRelationLoadInResourceDataRule($this->createReflectionProvider());
    }

    /**
     * @return list<array{string, int}>
     */
    private function loadsItselfErrors(): array
    {
        $class = 'App\Http\Resources\LoadsItself';

        return [
            [$this->message($class, 'loadMissing'), 20],
            [$this->message($class, 'loadCount'), 27],
            [$this->message($class, 'loadSum'), 28],
            [$this->message($class, 'LOAD'), 29],
            [$this->message($class, 'load'), 34],
            [$this->message($class, 'load'), 35],
            [$this->message($class, 'loadMorph'), 40],
            [$this->message($class, 'load'), 48],
            [$this->message($class, 'Load'), 49],
            [$this->message($class, 'loadCount'), 50],
        ];
    }

    private function message(string $class, string $method): string
    {
        return sprintf(
            '%s calls %s(): a ResourceData class reads the relations its caller loaded and never loads them itself, or a list runs its queries once per row (ADR-0009). '
            . 'List the relation in EAGER_LOAD and load it where the models are fetched.',
            $class,
            $method,
        );
    }
}
