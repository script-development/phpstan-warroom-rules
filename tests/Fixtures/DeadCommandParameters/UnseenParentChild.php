<?php

declare(strict_types = 1);

namespace App\Console\Commands\DeadCommandParameters;

use Illuminate\Console\Attributes\Signature;

// Reported only when SilentParent's file is analysed too.
#[Signature('child:of-silent-parent')]
final class ChildOfSilentParent extends SilentParent
{
    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}

#[Signature('child:calls-silent-parent')]
final class ChildCallingSilentParent extends SilentParent
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['force', null, 1, '']];
    }
}
