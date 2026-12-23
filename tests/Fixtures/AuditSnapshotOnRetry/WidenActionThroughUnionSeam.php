<?php

declare(strict_types = 1);

namespace App\Actions\Foo;

use App\Models\Widget;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenUpdateThroughUnionSeam
{
    public function __construct(
        private ConnectionInterface $connection,
        private WidenRecordWidgetChangeAction|WidenRenameWidgetAction $change,
    ) {}

    public function execute(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $model->name = 'x';
            $model->save();
            $this->change->execute($model);
        }, 3);
    }
}
