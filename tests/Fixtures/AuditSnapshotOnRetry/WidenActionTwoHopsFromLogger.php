<?php

declare(strict_types = 1);

namespace App\Actions\Foo;

use App\Models\Widget;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenForwardWidgetChangeAction
{
    public function __construct(
        private WidenRecordWidgetChangeAction $recordChange,
    ) {}

    public function execute(Widget $model): void
    {
        $this->recordChange->execute($model);
    }
}

final readonly class WidenUpdateTwoHopsFromLogger
{
    public function __construct(
        private ConnectionInterface $connection,
        private WidenForwardWidgetChangeAction $forwardChange,
    ) {}

    public function execute(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $model->name = 'x';
            $model->save();
            $this->forwardChange->execute($model);
        }, 3);
    }
}
