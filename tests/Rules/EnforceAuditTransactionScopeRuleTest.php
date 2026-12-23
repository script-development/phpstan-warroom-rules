<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\EnforceAuditTransactionScopeRule;

use function sprintf;

/**
 * @extends RuleTestCase<EnforceAuditTransactionScopeRule>
 */
final class EnforceAuditTransactionScopeRuleTest extends RuleTestCase
{
    public function testCompliantPostCommitMutation(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/CompliantPostCommitMutation.php'],
            [],
        );
    }

    public function testCompliantSentinelReturn(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/CompliantSentinelReturn.php'],
            [],
        );
    }

    public function testCompliantAuditOnlyAction(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/CompliantAuditOnlyAction.php'],
            [],
        );
    }

    public function testViolationGuardLoginInsideClosure(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ViolationGuardLoginInsideClosure.php'],
            [
                [
                    $this->message(
                        'App\Actions\Auth\ViolationGuardLoginInsideClosure',
                        'StatefulGuard',
                        'login',
                    ),
                    23,
                ],
            ],
        );
    }

    public function testViolationSessionPutInsideClosure(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ViolationSessionPutInsideClosure.php'],
            [
                [
                    $this->message(
                        'App\Actions\Auth\ViolationSessionPutInsideClosure',
                        'Session',
                        'put',
                    ),
                    23,
                ],
            ],
        );
    }

    public function testViolationCacheFacadeInsideClosure(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ViolationCacheFacadeInsideClosure.php'],
            [
                [
                    $this->message(
                        'App\Actions\Widget\ViolationCacheFacadeInsideClosure',
                        'Cache',
                        'put',
                    ),
                    25,
                ],
            ],
        );
    }

    public function testViolationBusDispatchInsideClosure(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ViolationBusDispatchInsideClosure.php'],
            [
                [
                    $this->message(
                        'App\Actions\Widget\ViolationBusDispatchInsideClosure',
                        'Bus',
                        'dispatch',
                    ),
                    25,
                ],
            ],
        );
    }

    public function testViolationMailSendInsideClosure(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ViolationMailSendInsideClosure.php'],
            [
                [
                    $this->message(
                        'App\Actions\Widget\ViolationMailSendInsideClosure',
                        'Mailer',
                        'send',
                    ),
                    26,
                ],
            ],
        );
    }

    public function testViolationNotificationSendInsideClosure(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ViolationNotificationSendInsideClosure.php'],
            [
                [
                    $this->message(
                        'App\Actions\Widget\ViolationNotificationSendInsideClosure',
                        'Notification',
                        'send',
                    ),
                    26,
                ],
            ],
        );
    }

    public function testViolationStorageDeleteInsideClosure(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ViolationStorageDeleteInsideClosure.php'],
            [
                [
                    $this->message(
                        'App\Actions\Widget\ViolationStorageDeleteInsideClosure',
                        'Storage',
                        'delete',
                    ),
                    24,
                ],
            ],
        );
    }

    public function testReadMethodsAllowedInsideClosure(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ReadMethodsAllowedInsideClosure.php'],
            [],
        );
    }

    public function testNonActionNamespaceSkipped(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/NonActionNamespaceSkipped.php'],
            [],
        );
    }

    public function testEmptyExecuteMethodSkipped(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/EmptyExecuteMethodSkipped.php'],
            [],
        );
    }

    public function testNonClosureTransactionArgumentSkipped(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/NonClosureTransactionArgumentSkipped.php'],
            [],
        );
    }

    public function testNestedTransactionMutationDetected(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/NestedTransactionMutationDetected.php'],
            [
                [
                    $this->message(
                        'App\Actions\Widget\NestedTransactionMutationDetected',
                        'Cache',
                        'put',
                    ),
                    24,
                ],
            ],
        );
    }

    public function testArrowFunctionClosureSupported(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ArrowFunctionClosureSupported.php'],
            [
                [
                    $this->message(
                        'App\Actions\Widget\ArrowFunctionClosureSupported',
                        'Session',
                        'put',
                    ),
                    23,
                ],
            ],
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

    /**
     * WR-1291. PHP dispatches method names case-insensitively, so an upper- or
     * mixed-case call is read as its lower-case spelling.
     */
    public function testReadsAMethodNameRegardlessOfCase(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/CaseFolding/Actions.php',
            ],
            [
                [$this->message('App\Actions\CaseFolding\UpperCaseCacheInsideTransaction', 'Cache', 'PUT'), 59],
                [$this->message('App\Actions\CaseFolding\UpperCaseStaticTransactionSessionPut', 'Session', 'PUT'), 144],
            ],
        );
    }

    public function testViolationInjectedFacadeServiceInsideClosure(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/FacadeServices/_stubs.php',
                __DIR__ . '/../Fixtures/AuditTransactionScope/ViolationInjectedFacadeServiceInsideClosure.php',
            ],
            [
                [$this->message('App\Actions\Auth\ViolationInjectedFacadeServiceInsideClosure', 'AuthManager', 'login'), 27],
                [$this->message('App\Actions\Auth\ViolationInjectedFacadeServiceInsideClosure', 'CacheManager', 'put'), 28],
                [$this->message('App\Actions\Auth\ViolationInjectedFacadeServiceInsideClosure', 'SessionManager', 'put'), 29],
            ],
        );
    }

    public function testCompliantInjectedFacadeService(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/FacadeServices/_stubs.php',
                __DIR__ . '/../Fixtures/AuditTransactionScope/CompliantInjectedFacadeService.php',
            ],
            [],
        );
    }

    public function testCompliantAfterCommitMutation(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/CompliantAfterCommitMutation.php'],
            [],
        );
    }

    public function testViolationMutationOutsideAfterCommit(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AuditTransactionScope/ViolationMutationOutsideAfterCommit.php'],
            [
                [$this->message('App\Actions\Auth\ViolationMutationOutsideAfterCommit', 'FilesystemManager', 'delete'), 30],
                [$this->message('App\Actions\Auth\ViolationMutationOutsideAfterCommit', 'FilesystemManager', 'delete'), 31],
                [$this->message('App\Actions\Auth\ViolationMutationOutsideAfterCommit', 'FilesystemManager', 'delete'), 32],
                [$this->message('App\Actions\Auth\ViolationMutationOutsideAfterCommit', 'FilesystemManager', 'delete'), 33],
            ],
        );
    }

    public function testReadsAClassNameRegardlessOfCase(): void
    {
        $this->analyse(
            [
                __DIR__ . '/../Fixtures/CaseFolding/Names/Actions.php',
            ],
            [
                [$this->message('App\Actions\CaseFolding\Names\LowerCaseFacadeInsideTransaction', 'cache', 'put'), 29],
                [$this->message('App\Actions\CaseFolding\Names\LowerCaseContractInsideTransaction', 'repository', 'restoreLock'), 48],
            ],
        );
    }

    protected function getRule(): Rule
    {
        return new EnforceAuditTransactionScopeRule;
    }

    private function message(string $classFqcn, string $typeShortName, string $method): string
    {
        return sprintf(
            'Action %s mutates non-transactional state (%s::%s) inside a database transaction closure. '
            . 'ADR-0029 (Audit Row Durability Contract) requires non-transactional state mutation to happen '
            . 'post-commit outside the closure, so an audit-write failure cannot leave observable side effects '
            . 'without an audit row.',
            $classFqcn,
            $typeShortName,
            $method,
        );
    }
}
