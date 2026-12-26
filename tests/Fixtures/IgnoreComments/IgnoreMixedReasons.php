<?php

declare(strict_types = 1);

final class IgnoreMixedReasons
{
    public function handle(): void
    {
        undefinedFixtureHelper(UNDEFINED_FIXTURE_CONSTANT); // @phpstan-ignore function.notFound (the reason a reviewer reads), constant.notFound
    }
}
