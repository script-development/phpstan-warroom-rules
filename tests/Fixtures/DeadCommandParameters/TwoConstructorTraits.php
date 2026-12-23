<?php

declare(strict_types = 1);

namespace App\Console\Concerns\DeadCommandParameters;

trait FirstConstructor
{
    public function __construct()
    {
        parent::__construct();
    }
}

trait SecondConstructor
{
    public function __construct()
    {
        parent::__construct();
        $this->specifyParameters();
    }
}
