<?php

declare(strict_types = 1);

namespace App\Models\CredentialCastBypass;

trait ResultCacheHasCasts
{
    /** @var array<string, string> */
    protected $casts = [
        'name' => 'string',
    ];
}
