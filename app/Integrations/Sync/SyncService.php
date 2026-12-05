<?php

namespace App\Integrations\Sync;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use App\Integrations\IntegrationException;
use App\Models\DataSource;
use App\Models\SyncRun;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

class SyncService
{
    public function syncer(Provider $provider): Syncer
    {
        return app(match ($provider) {
            Provider::Ga4 => Ga4Syncer::class,
            Provider::Gsc => GscSyncer::class,
            Provider::GoogleAds => GoogleAdsSyncer::class,
            Provider::Facebook => FacebookSyncer::class,
            Provider::Instagram => InstagramSyncer::class,
        });
    }

    public function writer(Provider $provider): MetricWriter
    {
        return new MetricWriter((int) config("integrations.{$provider->value}.final_after_days", 3));
    }

    /**
     * Khoảng cần đồng bộ:
     *  - Chưa có dữ liệu: lùi lại backfill_days.
     *  - Đã có: từ ngày sau ngày chốt cuối cùng (bù khoảng trống nếu server từng ngừng),
     *    nhưng ít nhất là cả cửa sổ ghi đè.
     */
    public function rangeFor(DataSource $source): array
    {
        $syncer = $this->syncer($source->provider);
        $to = $syncer->latestAvailableDate();
        $writer = $this->writer($source->provider);

        $lastFinal = DB::table('metrics_daily')
            ->where('data_source_id', $source->id)
            ->where('is_final', true)
            ->max('date');

        if ($lastFinal === null && ! DB::table('metrics_daily')->where('data_source_id', $source->id)->exists()) {
            $from = CarbonImmutable::today()->subDays(config('integrations.backfill_days'));
        } else {
            $afterFinal = $lastFinal ? CarbonImmutable::parse($lastFinal)->addDay() : $writer->finalCutoff();
            $from = $afterFinal->min($writer->finalCutoff());
        }

        return [$from->min($to), $to];
    }

    public function run(DataSource $source, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): SyncRun
    {
        // Dữ liệu mẫu không có tài khoản thật: gọi API sẽ lỗi và làm nguồn chuyển sang "lỗi" → bỏ qua, giữ nguyên trạng thái
        if ($source->isDemo()) {
            return new SyncRun(['data_source_id' => $source->id, 'status' => 'skipped', 'rows' => 0, 'error' => 'Nguồn dữ liệu mẫu, không đồng bộ.']);
        }

        $source->loadMissing('connection');
        [$defaultFrom, $defaultTo] = $this->rangeFor($source);
        $from ??= $defaultFrom;
        $to ??= $defaultTo;

        $run = SyncRun::create([
            'data_source_id' => $source->id,
            'from_date' => $from,
            'to_date' => $to,
            'status' => 'running',
            'started_at' => now(),
        ]);

        $warnings = [];
        try {
            $rows = $this->syncer($source->provider)->sync($source, $from, $to, $this->writer($source->provider), $warnings);

            $run->update([
                'status' => $warnings ? 'partial' : 'success',
                'rows' => $rows,
                'error' => $warnings ? implode("\n", array_slice($warnings, 0, 20)) : null,
                'finished_at' => now(),
            ]);
            $source->update(['last_synced_at' => now(), 'status' => SourceStatus::Connected, 'last_error' => null]);
        } catch (Throwable $e) {
            $run->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now()]);
            $source->update([
                'status' => $e instanceof IntegrationException && $e->needsReauth ? SourceStatus::NeedsAuth : SourceStatus::Error,
                'last_error' => mb_substr($e->getMessage(), 0, 1000),
            ]);
            report($e);
        }

        return $run;
    }
}
