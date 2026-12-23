<?php

declare(strict_types = 1);

namespace App\Actions\CaseFolding\Names;

use App\Audit\WidgetAuditLogger;
use App\Models\Widget;
use Illuminate\Contracts\Cache\repository;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\databasemanager;
use Illuminate\Filesystem\FilesystemManager;
use Illuminate\Support\Facades\cache;
use Illuminate\Support\Facades\date;
use Illuminate\Support\Facades\db;

final readonly class LowerCaseFacadeInsideTransaction
{
    public function __construct(
        private ConnectionInterface $db,
        private WidgetAuditLogger $logger,
    ) {}

    public function execute(Widget $widget): void
    {
        $this->db->transaction(function() use ($widget): void {
            $widget->refresh();
            $widget->save();
            cache::put('widget.' . $widget->id, $widget);
            $this->logger->logUpdated($widget);
        }, 3);
    }
}

final readonly class LowerCaseContractInsideTransaction
{
    public function __construct(
        private ConnectionInterface $db,
        private repository $cache,
        private WidgetAuditLogger $logger,
    ) {}

    public function execute(Widget $widget): void
    {
        $this->db->transaction(function() use ($widget): void {
            $widget->refresh();
            $widget->save();
            $this->cache->restoreLock('widget.' . $widget->id, 'owner');
            $this->logger->logUpdated($widget);
        }, 3);
    }
}

final readonly class LowerCaseFacadeAfterCommit
{
    public function __construct(
        private ConnectionInterface $db,
        private WidgetAuditLogger $logger,
        private FilesystemManager $files,
    ) {}

    public function execute(Widget $widget, string $path): void
    {
        $this->db->transaction(function() use ($widget, $path): void {
            $widget->refresh();
            $widget->save();
            $this->logger->logUpdated($widget);
            db::afterCommit(fn() => $this->files->delete($path));
        }, 3);
    }
}

final readonly class LowerCaseNonDatabaseService
{
    public function __construct(
        private ConnectionInterface $connection,
        private repository $cache,
    ) {}

    public function execute(): void
    {
        $this->cache->delete('a');
        $this->cache->delete('b');
    }
}

final readonly class LowerCaseDatabaseManager
{
    public function __construct(
        private databasemanager $db,
    ) {}

    public function execute(): void
    {
        $this->db->connection()->statement('SELECT 1');
    }
}

final class LowerCaseDateFacade
{
    public function execute(string $raw): mixed
    {
        return date::parse($raw);
    }
}
