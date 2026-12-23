<?php

declare(strict_types = 1);

namespace App\Imports;

use App\Support\LeafReader;

final class NullMeansAbsentHelper
{
    public function __construct(
        private LeafReader $reader,
    ) {}

    public function listedStatic(mixed $leaf): string
    {
        return LeafReader::staticText($leaf) ?? '';
    }

    public function listedInstance(mixed $leaf): string
    {
        return $this->reader->text($leaf) ?? '';
    }

    public function unlisted(mixed $leaf): int
    {
        return $this->reader->number($leaf) ?? 0;
    }
}
