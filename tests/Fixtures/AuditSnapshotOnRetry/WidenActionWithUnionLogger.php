<?php

declare(strict_types = 1);

namespace App\Actions\Foo;

use App\Audit\AiOutboundLogger;
use App\Audit\WidgetAuditLogger;
use App\Models\Widget;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenUpdateWithUnionLogger
{
    public function __construct(
        private ConnectionInterface $connection,
        private AiOutboundLogger|WidgetAuditLogger|null $logger,
        private string $channel,
    ) {}

    public function execute(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $model->name = 'x';
            $model->save();
        }, 3);
    }
}
