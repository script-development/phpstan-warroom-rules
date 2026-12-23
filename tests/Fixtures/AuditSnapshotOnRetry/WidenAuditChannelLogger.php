<?php

declare(strict_types = 1);

namespace App\Audit;

use App\Models\Widget;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenAuthEventLogger
{
    public function __construct(
        private ConnectionInterface $connection,
    ) {}

    public function log(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $model->name = 'x';
            $model->save();
        }, 3);
    }
}
