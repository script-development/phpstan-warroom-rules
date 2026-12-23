<?php

declare(strict_types = 1);

namespace App\Imports;

use App\Support\LeafReader;

final class TypedRefusalFallback
{
    public function __construct(
        private LeafReader $reader,
    ) {}

    public function refusal(mixed $leaf): false|int|null
    {
        return $this->reader->number($leaf) ?? false;
    }

    public function zeroInARefusingReader(mixed $leaf): false|int|null
    {
        return $this->reader->number($leaf) ?? 0;
    }

    public function closureInARefusingReader(mixed $leaf): false|int|null
    {
        $read = function(mixed $value): bool|int {
            return $this->reader->number($value) ?? false;
        };

        return $read($leaf);
    }

    public function arrowFunctionInARefusingReader(mixed $leaf): false|int|null
    {
        $read = fn(mixed $value): bool|int => $this->reader->number($value) ?? false;

        return $read($leaf);
    }

    public function assignedInARefusingReader(mixed $leaf): false|int|null
    {
        $read = $this->reader->number($leaf) ?? false;

        return $read;
    }

    public function nestedInARefusingReader(mixed $leaf): false|int|null
    {
        return $this->refuse($this->reader->number($leaf) ?? false);
    }

    public function readerThatNeverAnswersFalse(mixed $leaf): ?string
    {
        $flag = $this->reader->number($leaf) ?? false;

        return $flag === false ? null : 'read';
    }

    private function refuse(false|int|null $read): false|int|null
    {
        return $read;
    }
}

$topLevel = (new LeafReader)->number(1) ?? false;
