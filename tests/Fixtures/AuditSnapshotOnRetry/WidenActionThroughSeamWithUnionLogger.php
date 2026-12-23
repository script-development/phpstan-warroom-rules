<?php

declare(strict_types = 1);

namespace App\Actions\Foo;

use App\Audit\AiOutboundLogger;
use App\Audit\WidgetAuditLogger;
use App\Models\Widget;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenNotifyWidgetChangeAction
{
    public function __construct(
        private AiOutboundLogger|WidgetAuditLogger $logger,
    ) {}

    public function execute(Widget $model): void {}
}

final readonly class WidenUpdateThroughSeamWithUnionLogger
{
    public function __construct(
        private ConnectionInterface $connection,
        private WidenNotifyWidgetChangeAction $notifyChange,
    ) {}

    public function execute(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $model->name = 'x';
            $model->save();
            $this->notifyChange->execute($model);
        }, 3);
    }
}
