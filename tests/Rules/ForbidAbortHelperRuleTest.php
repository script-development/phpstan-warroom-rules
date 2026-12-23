<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidAbortHelperRule;

/**
 * @extends RuleTestCase<ForbidAbortHelperRule>
 */
final class ForbidAbortHelperRuleTest extends RuleTestCase
{
    public function testFlagsAbortCall(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AbortHelper/UsesAbort.php'],
            [
                [
                    'Use of abort() is forbidden. Throw a proper HTTP exception instead (e.g., NotFoundHttpException, UnauthorizedHttpException, HttpException).',
                    9,
                ],
            ],
        );
    }

    public function testFlagsAbortIfCall(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AbortHelper/UsesAbortIf.php'],
            [
                [
                    'Use of abort_if() is forbidden. Throw a proper HTTP exception instead (e.g., NotFoundHttpException, UnauthorizedHttpException, HttpException).',
                    9,
                ],
            ],
        );
    }

    public function testPrescribesADomainExceptionInsideActions(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AbortHelper/UsesAbortInAction.php'],
            [
                [
                    'Use of abort_unless() is forbidden. Actions must not raise HTTP-layer errors — throw a domain exception the exception renderer maps to a status.',
                    11,
                ],
            ],
        );
    }

    public function testPrescribesADomainExceptionInsideActionsSpelledInAnotherCase(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AbortHelper/UsesAbortInLowercaseActionsNamespace.php'],
            [
                [
                    'Use of abort_unless() is forbidden. Actions must not raise HTTP-layer errors — throw a domain exception the exception renderer maps to a status.',
                    11,
                ],
            ],
        );
    }

    public function testPrescribesAnHttpExceptionOutsideTheActionsNamespaceBoundary(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AbortHelper/UsesAbortInActionsLegacy.php'],
            [
                [
                    'Use of abort() is forbidden. Throw a proper HTTP exception instead (e.g., NotFoundHttpException, UnauthorizedHttpException, HttpException).',
                    11,
                ],
            ],
        );
    }

    public function testIgnoresExplicitException(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/AbortHelper/ThrowsHttpException.php'],
            [],
        );
    }

    public function testReadsAFunctionNameRegardlessOfCase(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/CaseFolding/Names/Services.php'],
            [
                [
                    'Use of ABORT() is forbidden. Throw a proper HTTP exception instead (e.g., NotFoundHttpException, UnauthorizedHttpException, HttpException).',
                    21,
                ],
                [
                    'Use of Abort_If() is forbidden. Throw a proper HTTP exception instead (e.g., NotFoundHttpException, UnauthorizedHttpException, HttpException).',
                    26,
                ],
            ],
        );
    }

    protected function getRule(): Rule
    {
        return new ForbidAbortHelperRule;
    }
}
