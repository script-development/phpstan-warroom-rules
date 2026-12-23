<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Collectors\ConsoleCommandCollector;
use ScriptDevelopment\PhpstanWarroomRules\Collectors\ConsoleCommandMethodCollector;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidDeadCommandParametersRule;

use function sprintf;

/**
 * @extends RuleTestCase<ForbidDeadCommandParametersRule>
 */
final class ForbidDeadCommandParametersRuleTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/DeadCommandParameters/';

    private const string MESSAGE = '%s has a signature, so Illuminate\Console\Command never calls specifyParameters() and %s never read. '
        . 'Declare them in the signature, or call $this->specifyParameters() after parent::__construct().';

    private const string NAMESPACE = 'App\Console\Commands\DeadCommandParameters\\';

    public function testReportsAnOverrideNoConstructorRegisters(): void
    {
        $this->analyse([self::FIXTURES . 'ReportedShapes.php'], [
            [sprintf(self::MESSAGE, self::NAMESPACE . 'OwnOverrideUnderSignature', 'getOptions() is'), 12],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'TraitConstructorShadowed', 'getOptions() is'), 30],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'BothUnderSignatureProperty', 'getOptions() and getArguments() are'), 42],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'RecursiveHelper', 'getOptions() is'), 63],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'RegistersAnotherInstance', 'getOptions() is'), 87],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'OverridesTheStaticHelper', 'getOptions() is'), 120],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'RegistersOnlyInAClosure', 'getOptions() is'), 135],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'RegistersOnlyInAnAnonymousClass', 'getOptions() is'), 155],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'AssignsTheSignatureFirst', 'getOptions() is'), 178],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'AssignsTheSignatureAfterAParentHelper', 'getOptions() is'), 195],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'CallsAParentHelperAfterTheConstructor', 'getOptions() is'), 213],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'OverridesTheProtectedHelper', 'getOptions() is'), 245],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'OverridesAGrandparentPrivateHelper', 'getOptions() is'), 277],
        ]);
    }

    public function testStaysSilentWhereTheParametersAreRegisteredOrNoneAreOverridden(): void
    {
        $this->analyse([self::FIXTURES . 'SilentShapes.php', self::FIXTURES . 'RegistersTenantsOption.php'], []);
    }

    public function testReportsThroughATraitConstructorThisRunAnalysed(): void
    {
        $this->analyse([self::FIXTURES . 'TraitShapes.php', self::FIXTURES . 'TwoConstructorTraits.php'], [
            [sprintf(self::MESSAGE, self::NAMESPACE . 'TraitConstructorDoesNotRegister', 'getOptions() is'), 31],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'InsteadofConstructor', 'getOptions() is'), 46],
        ]);
    }

    public function testDeclinesATraitThisRunDidNotAnalyse(): void
    {
        $this->analyse([self::FIXTURES . 'TraitShapes.php'], []);
    }

    public function testDeclinesAParentThisRunDidNotAnalyse(): void
    {
        $this->analyse([self::FIXTURES . 'UnseenParentChild.php'], []);
    }

    public function testReportsThroughAParentThisRunAnalysed(): void
    {
        $this->analyse([self::FIXTURES . 'UnseenParentChild.php', self::FIXTURES . 'UnseenParent.php'], [
            [sprintf(self::MESSAGE, self::NAMESPACE . 'ChildOfSilentParent', 'getOptions() is'), 10],
            [sprintf(self::MESSAGE, self::NAMESPACE . 'ChildCallingSilentParent', 'getOptions() is'), 22],
        ]);
    }

    protected function getRule(): Rule
    {
        return new ForbidDeadCommandParametersRule(self::createReflectionProvider());
    }

    protected function getCollectors(): array
    {
        return [
            new ConsoleCommandCollector(self::createReflectionProvider()),
            new ConsoleCommandMethodCollector(self::createReflectionProvider()),
        ];
    }
}
