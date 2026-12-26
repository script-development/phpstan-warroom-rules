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

final class Listed
{
    public function __construct()
    {
        echo 'listed';
    }
}

final class InAttribute
{
    public function __construct()
    {
        echo 'attribute';
    }
}

final class Compared
{
    public function __construct()
    {
        echo 'compared';
    }
}

final class Returned
{
    public function __construct()
    {
        echo 'returned';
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
        return mb_trim(self::class);
    }
}

final class ReportSeeder extends Seeder
{
    public function __construct()
    {
        echo 'seeder';
    }
}

final class OnAction
{
    public function __construct()
    {
        echo 'action';
    }
}

final class OnHelper
{
    public function __construct()
    {
        echo 'helper';
    }
}

final class PassedAlong
{
    public function __construct()
    {
        echo 'passed';
    }
}

final class Reader
{
    public function handle(Typed $typed, ?Nullable $nullable): void
    {
        var_dump($typed, $nullable);
    }

    public function show(PassedAlong $passed): void
    {
        var_dump($passed);
    }
}

final class IdleReader
{
    public function authorize(OnlyForTheDead $dead): void
    {
        var_dump($dead);
    }
}

final class ReaderController
{
    public function show(OnAction $action): void
    {
        $this->help($action);
    }

    private function help(OnAction|OnHelper $helper): void
    {
        var_dump($helper);
    }
}

final class InInvoke
{
    public function __construct()
    {
        echo 'InInvoke';
    }
}

final class InAfter
{
    public function __construct()
    {
        echo 'InAfter';
    }
}

final class InBoot
{
    public function __construct()
    {
        echo 'InBoot';
    }
}

final class InRules
{
    public function __construct()
    {
        echo 'InRules';
    }
}

final class InRun
{
    public function __construct()
    {
        echo 'InRun';
    }
}

final class InConstructor
{
    public function __construct()
    {
        echo 'constructor';
    }
}

final class FilledIn
{
    public function __construct(InConstructor $one)
    {
        var_dump($one);
    }

    public function __invoke(InInvoke $one): void
    {
        var_dump($one);
    }

    public function after(InAfter $one): void
    {
        var_dump($one);
    }

    public function boot(InBoot $one): void
    {
        var_dump($one);
    }

    public function rules(InRules $one): void
    {
        var_dump($one);
    }

    public function run(InRun $one): void
    {
        var_dump($one);
    }
}

function named(): string
{
    return Returned::class;
}

#[\Deprecated(InAttribute::class)]
function start(): void
{
    (new Reader)->handle(...app()->make(Handed::class));
    (new Reader)->show(...app());
    (new FilledIn(...app()))->__invoke(...app());
    (new FilledIn(...app()))->after(...app());
    (new FilledIn(...app()))->boot(...app());
    (new FilledIn(...app()))->rules(...app());
    (new FilledIn(...app()))->run(...app());
    (new ReaderController)->show(...app());
    var_dump(trim(...), [Listed::class], named() === Compared::class);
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
