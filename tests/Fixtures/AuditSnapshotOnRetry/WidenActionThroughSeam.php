<?php

declare(strict_types = 1);

namespace App\Actions\Foo;

use App\Audit\WidgetAuditLogger;
use App\Models\Widget;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenRecordWidgetChangeAction
{
    public function __construct(
        private WidgetAuditLogger $logger,
    ) {}

    public function execute(Widget $model): void
    {
        $this->logger->logUpdated($model);
    }
}

final readonly class WidenUpdateThroughSeamMissingRefresh
{
    public function __construct(
        private ConnectionInterface $connection,
        private string $source,
        private WidenRecordWidgetChangeAction $recordChange,
    ) {}

    public function execute(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $model->name = 'x';
            $model->save();
            $this->recordChange->execute($model);
        }, 3);
    }
}
