<?php

declare(strict_types = 1);

namespace App\Audit;

interface WidenPartnerAuditLogger {}

namespace App\Actions\Foo;

use App\Audit\WidenPartnerAuditLogger;
use App\Models\Widget;
use Countable;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenUpdateWithIntersectionLogger
{
    public function __construct(
        private ConnectionInterface $connection,
        private Countable&WidenPartnerAuditLogger $logger,
    ) {}

    public function execute(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $model->name = 'x';
            $model->save();
        }, 3);
    }
}
