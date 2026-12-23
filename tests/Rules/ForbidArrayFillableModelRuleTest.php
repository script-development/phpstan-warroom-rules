<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidArrayFillableModelRule;

use function sprintf;

/**
 * @extends RuleTestCase<ForbidArrayFillableModelRule>
 */
final class ForbidArrayFillableModelRuleTest extends RuleTestCase
{
    private const string MESSAGE = 'App\Models\ArrayFillableModel\%s declares %s, which sets how fill() mass-assigns its fields. Set each field by name; an existing model goes in the baseline (ADR-0019).';

    public function testFillablePropertyIsReported(): void
    {
        $this->analyse([$this->fixture('FillablePropertyModel')], [
            [sprintf(self::MESSAGE, 'FillablePropertyModel', '$fillable'), 9],
        ]);
    }

    public function testGuardedPropertyIsReported(): void
    {
        $this->analyse([$this->fixture('GuardedPropertyModel')], [
            [sprintf(self::MESSAGE, 'GuardedPropertyModel', '$guarded'), 9],
        ]);
    }

    public function testTotallyGuardedPropertyIsReported(): void
    {
        $this->analyse([$this->fixture('TotallyGuardedModel')], [
            [sprintf(self::MESSAGE, 'TotallyGuardedModel', '$guarded'), 9],
        ]);
    }

    public function testFillableAttributeIsReported(): void
    {
        $this->analyse([$this->fixture('FillableAttributeModel')], [
            [sprintf(self::MESSAGE, 'FillableAttributeModel', '#[Fillable]'), 10],
        ]);
    }

    public function testGuardedAttributeIsReported(): void
    {
        $this->analyse([$this->fixture('GuardedAttributeModel')], [
            [sprintf(self::MESSAGE, 'GuardedAttributeModel', '#[Guarded]'), 10],
        ]);
    }

    public function testUnguardedAttributeIsReported(): void
    {
        $this->analyse([$this->fixture('UnguardedAttributeModel')], [
            [sprintf(self::MESSAGE, 'UnguardedAttributeModel', '#[Unguarded]'), 10],
        ]);
    }

    public function testEachAttributeIsReported(): void
    {
        $this->analyse([$this->fixture('FillableAndUnguardedModel')], [
            [sprintf(self::MESSAGE, 'FillableAndUnguardedModel', '#[Fillable]'), 11],
            [sprintf(self::MESSAGE, 'FillableAndUnguardedModel', '#[Unguarded]'), 11],
        ]);
    }

    public function testAliasedAttributeIsReported(): void
    {
        $this->analyse([$this->fixture('AliasedAttributeModel')], [
            [sprintf(self::MESSAGE, 'AliasedAttributeModel', '#[Fillable]'), 10],
        ]);
    }

    public function testAttributeNameIsComparedCaseFolded(): void
    {
        $this->analyse([$this->fixture('CaseFoldedAttributeModel')], [
            [sprintf(self::MESSAGE, 'CaseFoldedAttributeModel', '#[Guarded]'), 10],
        ]);
    }

    public function testAnotherNamespacesFillableAttributeIsNotReported(): void
    {
        $this->analyse([$this->fixture('OtherFillableAttributeModel')], []);
    }

    public function testModelWithoutDeclarationIsNotReported(): void
    {
        $this->analyse([$this->fixture('CleanModel')], []);
    }

    public function testClassThatIsNotAModelIsNotReported(): void
    {
        $this->analyse([$this->fixture('NotAModel')], []);
    }

    public function testPivotIsAModel(): void
    {
        $this->analyse([$this->fixture('FillablePivot')], [
            [sprintf(self::MESSAGE, 'FillablePivot', '$fillable'), 9],
        ]);
    }

    public function testMorphPivotIsAModel(): void
    {
        $this->analyse([$this->fixture('UnguardedMorphPivot')], [
            [sprintf(self::MESSAGE, 'UnguardedMorphPivot', '#[Unguarded]'), 10],
        ]);
    }

    public function testPivotsOwnUnguardedDefaultIsNotReported(): void
    {
        $this->analyse([$this->fixture('CleanPivot')], []);
    }

    public function testDeclarationThroughATraitIsReportedOnTheModel(): void
    {
        $this->analyse([$this->fixture('TraitDeclaringModel')], [
            [sprintf(self::MESSAGE, 'TraitDeclaringModel', '$fillable through trait App\Models\ArrayFillableModel\DeclaresFillable'), 9],
            [sprintf(self::MESSAGE, 'TraitDeclaringModel', '#[Guarded] through trait App\Models\ArrayFillableModel\CarriesGuardedAttribute'), 9],
        ]);
    }

    public function testParentModelIsReportedAtItsOwnDeclarationOnly(): void
    {
        $this->analyse([$this->fixture('UnguardedBaseModel'), $this->fixture('ChildOfUnguardedBaseModel')], [
            [sprintf(self::MESSAGE, 'UnguardedBaseModel', '$guarded'), 9],
        ]);
    }

    public function testAVendorParentsDeclarationIsReportedOnTheModel(): void
    {
        $this->analyse([$this->fixture('InheritsVendorGuarded')], [
            [sprintf(self::MESSAGE, 'InheritsVendorGuarded', '$guarded through parent Acme\Billing\UnguardedSubscription'), 9],
        ]);
    }

    public function testTheNearestVendorParentThatDeclaresIsReported(): void
    {
        $this->analyse([$this->fixture('InheritsThroughPlainVendorParent')], [
            [sprintf(self::MESSAGE, 'InheritsThroughPlainVendorParent', '$guarded through parent Acme\Billing\UnguardedSubscription'), 9],
        ]);
    }

    public function testAVendorParentsAttributeIsReportedOnTheModel(): void
    {
        $this->analyse([$this->fixture('InheritsVendorFillableAttribute')], [
            [sprintf(self::MESSAGE, 'InheritsVendorFillableAttribute', '#[Fillable] through parent Acme\Billing\FillableInvoice'), 9],
        ]);
    }

    public function testAVendorParentsTraitIsReportedOnTheModel(): void
    {
        $this->analyse([$this->fixture('InheritsVendorTraitGuarded')], [
            [sprintf(self::MESSAGE, 'InheritsVendorTraitGuarded', '$guarded through trait Acme\Billing\GuardsNothing through parent Acme\Billing\TraitGuardedReceipt'), 9],
        ]);
    }

    public function testAModelsOwnDeclarationIsReportedInsteadOfAVendorParents(): void
    {
        $this->analyse([$this->fixture('OwnFillableOverVendorGuarded')], [
            [sprintf(self::MESSAGE, 'OwnFillableOverVendorGuarded', '$fillable'), 9],
        ]);
    }

    public function testAnAppParentOverAVendorParentIsReportedAtItsOwnDeclarationOnly(): void
    {
        $this->analyse([$this->fixture('AppBaseOverVendorGuarded'), $this->fixture('ChildOfAppBaseOverVendorGuarded')], [
            [sprintf(self::MESSAGE, 'AppBaseOverVendorGuarded', '$fillable'), 9],
        ]);
    }

    public function testAClassInTheModelsOwnVendorFolderIsNotAVendorParent(): void
    {
        $this->analyse([__DIR__ . '/../Fixtures/ArrayFillableModel/vendor/acme/billing/src/AnalysedInVendorFolder.php'], []);
    }

    /**
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../Fixtures/ArrayFillableModel/vendor-stubs.neon'];
    }

    protected function getRule(): Rule
    {
        return new ForbidArrayFillableModelRule($this->createReflectionProvider());
    }

    private function fixture(string $name): string
    {
        return __DIR__ . '/../Fixtures/ArrayFillableModel/' . $name . '.php';
    }
}
