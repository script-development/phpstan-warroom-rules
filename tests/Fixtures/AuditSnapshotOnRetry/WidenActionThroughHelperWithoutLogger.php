<?php

declare(strict_types = 1);

namespace App\Actions\Foo;

use App\Models\Widget;
use Illuminate\Database\ConnectionInterface;

final readonly class WidenRenameWidgetAction
{
    public function execute(Widget $model): void
    {
        $model->name = 'x';
    }
}

final readonly class WidenUpdateThroughHelperWithoutLogger
{
    public function __construct(
        private ConnectionInterface $connection,
        private WidenRenameWidgetAction $rename,
        private string $label,
    ) {}

    public function execute(Widget $model): void
    {
        $this->connection->transaction(function() use ($model): void {
            $this->rename->execute($model);
            $model->save();
        }, 3);
    }
}
