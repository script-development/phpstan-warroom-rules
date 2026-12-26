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
            __DIR__ . '/dead-code-fixtures.neon',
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
            self::FIXTURES . 'Payloads.php',
            self::FIXTURES . 'Conventions.php',
            self::FIXTURES . 'Constructors.php',
        ], [
            ['Unused App\Support\DeadCode\ScopeOutsideModel::published', 12],
            ['Property App\Events\DeadCode\ArticlePublished::$secret is never read', 13],
            ['Unused App\Policies\DeadCode\CommentPolicy::hide', 18],
            ['Unused App\Conventions\DeadCode\UnreachedKind::Never', 22],
            ['Unused App\Models\DeadCode\Article::unattributed', 22],
            ['Property App\Conventions\DeadCode\Job::$attempts is never read', 29],
            ['Property App\Events\DeadCode\ArticleArchived::$title is never read', 29],
            ['Unused App\Policies\DeadCode\ArticlePolicy::share', 34],
            ['Property App\Conventions\DeadCode\Letter::$internal is never read', 36],
            ['Unused App\Policies\DeadCode\ArticlePolicy::unreached', 49],
            ['Property App\Events\DeadCode\ArticleViewed::$articleId is never read', 52],
            ['Unused App\Conventions\DeadCode\Wrapper::stream_open', 57],
            ['Property App\Conventions\DeadCode\PlainThing::$tries is never read', 65],
            ['Unused App\Constructors\DeadCode\Compared::__construct', 67],
            ['Property App\Http\DeadCode\KeptDto::$neverSent is never read', 74],
            ['Unused App\Conventions\DeadCode\PlanChannel::leave', 75],
            ['Unused App\Constructors\DeadCode\Returned::__construct', 75],
            ['Property App\Http\DeadCode\Envelope::$leftOut is never read', 82],
            ['Unused App\Constructors\DeadCode\Nobody::__construct', 83],
            ['Unused App\Conventions\DeadCode\PlanController::hidden', 85],
            ['Unused App\Conventions\DeadCode\Address::FAX', 92],
            ['Property App\Conventions\DeadCode\Address::$country is never read', 96],
            ['Unused App\Constructors\DeadCode\OnlyStatic::__construct', 99],
            ['Unused App\Conventions\DeadCode\Address::unprinted', 109],
            ['Property App\Http\DeadCode\InternalDto::$unread is never read', 127],
            ['Unused App\Constructors\DeadCode\OnHelper::__construct', 128],
            ['Unused App\Constructors\DeadCode\PassedAlong::__construct', 136],
            ['Unused App\Constructors\DeadCode\IdleReader::authorize', 157, 'Thus App\Constructors\DeadCode\OnlyForTheDead::__construct is transitively unused'],
            ['Unused App\Policies\DeadCode\TagRules::__construct', 291],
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
