<?php

declare(strict_types = 1);

namespace App\Console\Commands\DeadCommandParameters;

use Illuminate\Console\Command;

abstract class SilentParent extends Command
{
    public function __construct()
    {
        parent::__construct();
    }
}
