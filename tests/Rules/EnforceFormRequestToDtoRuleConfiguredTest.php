<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\EnforceFormRequestToDtoRule;

/**
 * The consumer path: `formRequestToDtoMethodNames` set in a `phpstan.neon` that
 * includes the shipped `extension.neon` reaches the rule.
 *
 * @extends RuleTestCase<EnforceFormRequestToDtoRule>
 */
final class EnforceFormRequestToDtoRuleConfiguredTest extends RuleTestCase
{
    public function testANameConfiguredInNeonSatisfiesTheContract(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/FormRequestToDto/_stubs.php',
                __DIR__ . '/../Fixtures/FormRequestToDto/FilterDtoRequest.php',
                __DIR__ . '/../Fixtures/FormRequestToDto/CompliantToDtoRequest.php',
                __DIR__ . '/../Fixtures/FormRequestToDto/ViolatorRequest.php',
            ],
            [
                [
                    'App\Http\Requests\ViolatorRequest extends FormRequest but does not define a toDto()/toDtos() method, so its validated data can only reach an Action as a raw array (ADR-0012). Define toDto() returning the DTO the Action takes (toDtos() for a list), or list the class in the formRequestToDtoExemptClasses parameter.',
                    9,
                ],
            ],
        );
    }

    /**
     * @return array<int, string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../extension.neon',
            __DIR__ . '/../Fixtures/FormRequestToDto/dto-method-names.neon',
        ];
    }

    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(EnforceFormRequestToDtoRule::class);
    }
}
