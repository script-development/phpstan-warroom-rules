<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\Rules;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use RuntimeException;
use ScriptDevelopment\PhpstanWarroomRules\Rules\ForbidPreviousExceptionChainRule;

use function sprintf;

/**
 * @extends RuleTestCase<ForbidPreviousExceptionChainRule>
 */
final class ForbidPreviousExceptionChainRuleTest extends RuleTestCase
{
    private const string TIP = 'Log what is safe to keep, and construct the exception without $previous.';

    public function testAMarkedClassChainingAPreviousIsReported(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/PreviousExceptionChain/Clients.php'],
            [
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 22, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 27, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 32, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 39, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 44, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ReorderedException'), 49, self::TIP],
            ],
        );
    }

    public function testAMarkedExceptionChainingThroughAFactoryOrItsParentIsReported(): void
    {
        $this->analyse(
            [__DIR__ . '/../Fixtures/PreviousExceptionChain/Exceptions.php'],
            [
                [self::message('App\Exceptions\PreviousChain\MarkedFactoryException', 'App\Exceptions\PreviousChain\MarkedFactoryException'), 42, self::TIP],
                [self::message('App\Exceptions\PreviousChain\MarkedChainingConstructorException', RuntimeException::class), 58, self::TIP],
            ],
        );
    }

    public function testTheRuleResolvesFromExtensionNeon(): void
    {
        self::assertInstanceOf(ForbidPreviousExceptionChainRule::class, self::getContainer()->getByType(ForbidPreviousExceptionChainRule::class));
    }

    /**
     * @return list<string>
     */
    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__ . '/../../extension.neon'];
    }

    protected function getRule(): Rule
    {
        return new ForbidPreviousExceptionChainRule;
    }

    private static function message(string $marked, string $constructed): string
    {
        return sprintf('%s constructs %s with a $previous Throwable in a class marked @no-previous-chain: report() serialises every getPrevious() message, and a client exception\'s message carries part of the response body.', $marked, $constructed);
    }
}
