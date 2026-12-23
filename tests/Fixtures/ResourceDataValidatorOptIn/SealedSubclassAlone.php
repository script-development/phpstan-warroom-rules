<?php

declare(strict_types = 1);

namespace App\Http\Resources\Sealed;

final class SealedSubclassAlone extends SealedResourceData
{
    public const array EAGER_LOAD_COUNT = ['issues'];
}
