<?php

declare(strict_types = 1);

namespace App\Console\Commands\DeadCommandParameters;

use App\Console\Concerns\DeadCommandParameters\FirstConstructor;
use App\Console\Concerns\DeadCommandParameters\SecondConstructor;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

// Silent ones first: each is passed over, not the last read.
#[Signature('trait:no-override')]
final class NoOverrideBeforeTheReports extends Command {}

#[Signature('trait:constructor-registers')]
final class TraitConstructorRegistersBeforeTheReports extends Command
{
    use SecondConstructor;

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

// Reported only when the traits' file is analysed too.
#[Signature('trait:constructor-does-not-register')]
final class TraitConstructorDoesNotRegister extends Command
{
    use FirstConstructor;

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

// The registering constructor is the one left out.
#[Signature('trait:insteadof')]
final class InsteadofConstructor extends Command
{
    use FirstConstructor, SecondConstructor {
        FirstConstructor::__construct insteadof SecondConstructor;
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}
