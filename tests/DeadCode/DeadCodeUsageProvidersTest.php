<?php

declare(strict_types = 1);

namespace ScriptDevelopment\PhpstanWarroomRules\Tests\DeadCode;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use ShipMonk\PHPStan\DeadCode\Rule\DeadCodeRule;

/**
 * @extends RuleTestCase<DeadCodeRule>
 */
final class DeadCodeUsageProvidersTest extends RuleTestCase
{
    private const string FIXTURES = __DIR__ . '/../Fixtures/DeadCode/';

    public static function getAdditionalConfigFiles(): array
    {
        return [
            __DIR__ . '/../../vendor/shipmonk/dead-code-detector/rules.neon',
            __DIR__ . '/../../dead-code.neon',
        ];
    }

    /**
     * One analysis: the rule keeps what it collected from one run into the next.
     */
    public function testEachProviderMarksItsMembersAndLeavesTheRestReported(): void
    {
        $this->analyse([
            self::FIXTURES . 'routes.php',
            self::FIXTURES . 'ArticlePolicy.php',
            self::FIXTURES . 'ArticleController.php',
            self::FIXTURES . 'FeatureArticleController.php',
            self::FIXTURES . 'CommentPolicies.php',
            self::FIXTURES . 'Tag.php',
            self::FIXTURES . 'NotARoute.php',
            self::FIXTURES . 'Events.php',
            self::FIXTURES . 'Article.php',
            self::FIXTURES . 'ScopeOutsideModel.php',
        ], [
            ['Unused App\Support\DeadCode\ScopeOutsideModel::published', 12],
            ['Property App\Events\DeadCode\ArticlePublished::$secret is never read', 13],
            ['Unused App\Policies\DeadCode\CommentPolicy::hide', 18],
            ['Unused App\Models\DeadCode\Article::unattributed', 22],
            ['Property App\Events\DeadCode\ArticleArchived::$title is never read', 29],
            ['Unused App\Policies\DeadCode\ArticlePolicy::share', 34],
            ['Unused App\Policies\DeadCode\ArticlePolicy::unreached', 44],
            ['Property App\Events\DeadCode\ArticleViewed::$articleId is never read', 52],
        ]);
    }

    protected function getRule(): Rule
    {
        return self::getContainer()->getByType(DeadCodeRule::class);
    }

    protected function getCollectors(): array
    {
        return self::getContainer()->getServicesByTag('phpstan.collector');
    }
}
