<?php

namespace App\Modules\Progress\Console;

use App\Integrations\IntegrationException;
use App\Modules\Progress\Models\ProgressSource;
use App\Modules\Progress\Support\Importer;
use Illuminate\Console\Command;

/** Đọc lại Google Sheet tiến độ của mọi công ty đã bật tự đồng bộ (mẫu cột đã xác nhận). */
class SyncProgress extends Command
{
    protected $signature = 'progress:sync {--company= : chỉ một công ty}';

    protected $description = 'Đồng bộ Google Sheet tiến độ';

    public function handle(Importer $importer): int
    {
        $sources = ProgressSource::query()->whereNotNull('last_imported_at')
            ->when($this->option('company'), fn ($q, $id) => $q->where('company_id', $id), fn ($q) => $q->where('auto_sync', true))
            ->get();

        foreach ($sources as $source) {
            try {
                $s = $importer->import($source);
                $this->info("Công ty #{$source->company_id}: {$s['tasks']} task từ {$s['sheets']} sheet.");
            } catch (IntegrationException|\RuntimeException $e) {
                $source->update(['last_error' => $e->getMessage()]);
                $this->error("Công ty #{$source->company_id}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
