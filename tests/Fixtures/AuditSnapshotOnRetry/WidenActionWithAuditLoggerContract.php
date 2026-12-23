<?php

declare(strict_types = 1);

namespace App\Audit;

interface AuditLogger {}

namespace App\Actions\Foo;

use App\Audit\AuditLogger;
use App\Models\Widget;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenUpdateWithAuditLoggerContract
{
    public function __construct(
        private ConnectionInterface $connection,
        private AuditLogger $logger,
    ) {}

    public function execute(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $model->name = 'x';
            $model->save();
        }, 3);
    }
}
