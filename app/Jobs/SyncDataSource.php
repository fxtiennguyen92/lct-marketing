<?php

namespace App\Jobs;

use App\Enums\SourceStatus;
use App\Integrations\Sync\SyncService;
use App\Models\DataSource;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncDataSource implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 2;

    public int $backoff = 300;

    public function __construct(public DataSource $source) {}

    public function uniqueId(): string
    {
        return (string) $this->source->id;
    }

    public function handle(SyncService $sync): void
    {
        if (! $this->source->external_id || $this->source->status === SourceStatus::NeedsAuth) {
            return;
        }
        // Lần đầu lấy 90 ngày có thể lâu; không để giới hạn 30 giây của PHP cắt ngang
        @set_time_limit(0);
        $sync->run($this->source);
    }
}
