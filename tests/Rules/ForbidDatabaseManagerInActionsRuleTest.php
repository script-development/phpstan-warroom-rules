<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidDatabaseManagerInActionsRule;

/**
 * @extends RuleTestCase<ForbidDatabaseManagerInActionsRule>
 */
final class ForbidDatabaseManagerInActionsRuleTest extends RuleTestCase
{
    public function testFlagsDatabaseManagerInjection(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/DatabaseManagerInAction/InjectsDatabaseManager.php'],
            [
                [
                    'Actions must inject ConnectionInterface instead of DatabaseManager.',
                    12,
                ],
            ],
        );
    }

    public function testIgnoresConnectionInterfaceInjection(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/DatabaseManagerInAction/InjectsConnectionInterface.php'],
            [],
        );
    }

    public function testIgnoresClassesOutsideAppActions(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/DatabaseManagerInAction/NonActionWithDatabaseManager.php'],
            [],
        );
    }

    /**
     * WR-1291. A namespace that only shares the prefix's opening characters is
     * not inside it.
     */
    public function testIgnoresANamespaceThatOnlySharesThePrefixCharacters(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/NamespaceBoundary/ActionsLegacy.php',
            ],
            [],
        );
    }

    public function testReadsAClassNameRegardlessOfCase(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/CaseFolding/Names/Actions.php'],
            [
                [
                    'Actions must inject ConnectionInterface instead of DatabaseManager.',
                    90,
                ],
            ],
        );
    }

    protected function getRule(): Rule
    {
        return new ForbidDatabaseManagerInActionsRule;
    }
}
