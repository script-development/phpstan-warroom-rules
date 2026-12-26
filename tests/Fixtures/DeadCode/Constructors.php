<?php

declare(strict_types = 1);

namespace App\Constructors\DeadCode;

use Illuminate\Database\Seeder;

final class Typed
{
    public function __construct()
    {
        echo 'typed';
    }
}

final class Nullable
{
    public function __construct()
    {
        echo 'nullable';
    }
}

final class InClosure
{
    public function __construct()
    {
        echo 'closure';
    }
}

final class InArrow
{
    public function __construct()
    {
        echo 'arrow';
    }
}

final class Handed
{
    public function __construct()
    {
        echo 'handed';
    }
}

final class Dispatched
{
    public function __construct()
    {
        echo 'dispatched';
    }

    public static function dispatch(): void
    {
        echo 'dispatch';
    }
}

final class Nobody
{
    public function __construct()
    {
        echo 'nobody';
    }
}

final class OnlyForTheDead
{
    public function __construct()
    {
        echo 'dead';
    }
}

final class OnlyStatic
{
    public function __construct()
    {
        echo 'static';
    }

    public static function name(): string
    {
        return self::class;
    }
}

final class ReportSeeder extends Seeder
{
    public function __construct()
    {
        echo 'seeder';
    }
}

final class Reader
{
    public function read(Typed $typed, ?Nullable $nullable): void
    {
        var_dump($typed, $nullable);
    }

    public function never(OnlyForTheDead $dead): void
    {
        var_dump($dead);
    }
}

function start(): void
{
    (new Reader)->read(...app()->make(Handed::class));
    Dispatched::dispatch();
    echo OnlyStatic::name();
    array_map(static function(InClosure $one): void { var_dump($one); }, []);
    array_map(static fn(InArrow $one): bool => $one instanceof InArrow, []);
}

namespace App\Policies\DeadCode;

final class TagPolicy
{
    public function __construct()
    {
        echo 'policy';
    }
}

final class TagRules
{
    public function __construct()
    {
        echo 'rules';
    }
}
