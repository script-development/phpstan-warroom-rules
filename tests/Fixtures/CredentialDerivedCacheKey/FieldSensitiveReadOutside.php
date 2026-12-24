<?php

declare(strict_types = 1);

namespace App\CredentialDerivedCacheKey\FieldSensitiveRead;

final class Token
{
    public function __construct(
        public string $value,
    ) {}
}
