<?php

declare(strict_types = 1);

namespace App\Console\Concerns\DeadCommandParameters;

/**
 * Registers its option from its own constructor, as stancl/tenancy's
 * HasATenantsOption does.
 */
trait RegistersTenantsOption
{
    public function __construct()
    {
        parent::__construct();
        $this->specifyParameters();
    }

    /**
     * @return list<mixed>
     */
    protected function getOptions(): array
    {
        return [['tenants', null, 8, '']];
    }
}
