<?php

declare(strict_types = 1);

namespace App\Actions\Foo;

use App\Models\Widget;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenUpdateThroughSeamWithRefresh
{
    public function __construct(
        private ConnectionInterface $connection,
        private WidenRecordWidgetChangeAction $recordChange,
    ) {}

    public function execute(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $model->refresh();
            $model->name = 'x';
            $model->save();
            $this->recordChange->execute($model);
        }, 3);
    }
}
