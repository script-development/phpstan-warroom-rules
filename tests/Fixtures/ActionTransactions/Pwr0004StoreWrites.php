<?php

declare(strict_types = 1);

namespace App\Actions\Pwr0004;

use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Filesystem\Factory as FilesystemFactory;
use Illuminate\Filesystem\FilesystemManager;

final readonly class Pwr0004DiskWrites
{
    public function __construct(
        private FilesystemManager $filesystemManager,
    ) {}

    public function execute(object $a): void
    {
        $this->filesystemManager->disk('s3')->delete('a');
        $this->filesystemManager->drive()->delete('b');
        $a->save();
    }
}

final readonly class Pwr0004DiskWritesBesideTwoDatabaseWrites
{
    public function __construct(
        private FilesystemManager $filesystemManager,
    ) {}

    public function execute(object $a, object $b): void
    {
        $this->filesystemManager->disk('s3')->delete('a');
        $a->save();
        $b->delete();
    }
}

final readonly class Pwr0004DiskWritesThroughTheContract
{
    public function __construct(
        private FilesystemFactory $filesystem,
    ) {}

    public function execute(): void
    {
        $this->filesystem->disk()->delete('a');
        $this->filesystem->disk()->delete('b');
    }
}

final readonly class Pwr0004CacheManagerWrites
{
    public function __construct(
        private CacheManager $cacheManager,
    ) {}

    public function execute(object $a): void
    {
        $this->cacheManager->delete('a');
        $this->cacheManager->store('redis')->delete('b');
        $this->cacheManager->driver()->delete('c');
        $a->save();
    }
}

final readonly class Pwr0004CacheManagerWritesBesideTwoDatabaseWrites
{
    public function __construct(
        private CacheManager $cacheManager,
    ) {}

    public function execute(object $a, object $b): void
    {
        $this->cacheManager->delete('a');
        $a->save();
        $b->delete();
    }
}

final readonly class Pwr0004CacheWritesThroughTheContract
{
    public function __construct(
        private CacheFactory $cache,
    ) {}

    public function execute(): void
    {
        $this->cache->store()->delete('a');
        $this->cache->store()->delete('b');
    }
}

final readonly class Pwr0004DiskOnAnotherReceiver
{
    public function __construct(
        private Pwr0004RecordShelf $shelf,
    ) {}

    public function execute(): void
    {
        $this->shelf->disk()->delete();
        $this->shelf->disk()->delete();
    }
}

final readonly class Pwr0004RecordsOnAFilesystemManager
{
    public function __construct(
        private Pwr0004FilesystemManagerWithRecords $filesystemManager,
    ) {}

    public function execute(): void
    {
        $this->filesystemManager->records()->delete();
        $this->filesystemManager->records()->delete();
    }
}

final readonly class Pwr0004DatabaseWritesBesideStoreWrites
{
    public function __construct(
        private Pwr0004RecordShelf $shelf,
        private FilesystemManager $filesystemManager,
    ) {}

    public function execute(object $a): void
    {
        $this->shelf->delete();
        $a->posts()->create([]);
        $this->filesystemManager->disk()->delete('a');
        $this->filesystemManager->delete('b');
    }
}

final class Pwr0004RecordShelf
{
    public function disk(): object
    {
        return $this;
    }
}

final class Pwr0004FilesystemManagerWithRecords extends FilesystemManager
{
    public function records(): object
    {
        return $this;
    }
}
