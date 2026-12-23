<?php

declare(strict_types = 1);

namespace App\Models\CredentialCastBypass;

use Illuminate\Database\Eloquent\Model;

class ResultCachePropertyUser extends Model
{
    /** @var array<string, string> */
    protected $casts = [
        'name' => 'string',
    ];
}
