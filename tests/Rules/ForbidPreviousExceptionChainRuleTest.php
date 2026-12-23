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
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 21, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 26, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 31, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 38, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 43, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ReorderedException'), 48, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 81, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 86, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 91, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 96, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 104, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 112, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 143, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 151, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 159, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 167, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 175, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 226, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 247, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 255, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 264, self::TIP],
                [self::message('App\Services\PreviousChain\MarkedClient', 'App\Exceptions\PreviousChain\ClientFailedException'), 272, self::TIP],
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
