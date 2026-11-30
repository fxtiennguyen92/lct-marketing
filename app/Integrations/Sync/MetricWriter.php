<?php

namespace App\Integrations\Sync;

use App\Models\DataSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Ghi số liệu theo quy tắc cửa sổ ghi đè:
 *  - Ngày đã is_final = 1 thì không bao giờ ghi đè.
 *  - Ngày còn trong cửa sổ (chưa quá final_after_days) thì ghi đè mỗi lần đồng bộ.
 *  - Ngày vừa ra khỏi cửa sổ được ghi lần cuối với is_final = 1.
 */
class MetricWriter
{
    /**
     * Ảnh chụp các ô đã chốt, lấy MỘT lần cho cả lượt đồng bộ (mỗi lượt dùng một MetricWriter mới).
     * Nếu tính lại sau mỗi lần ghi thì chỉ số ghi đầu tiên của một ngày cũ sẽ "chốt" ngày đó
     * và các chỉ số/breakdown ghi sau của cùng ngày bị bỏ qua khi lấy lùi dữ liệu.
     *
     * @var array<string, array<string, true>>
     */
    private array $lockCache = [];

    public function __construct(private int $finalAfterDays) {}

    public function finalCutoff(): CarbonImmutable
    {
        return CarbonImmutable::today()->subDays($this->finalAfterDays);
    }

    public function isFinal(string $date): bool
    {
        return $date <= $this->finalCutoff()->format('Y-m-d');
    }

    /**
     * @param  iterable<array{date: string, metric: string, value: float|int, dimension?: string, dimension_value?: string}>  $rows
     */
    public function writeMetrics(DataSource $source, iterable $rows): int
    {
        // Khoá theo (ngày, chỉ số, chiều): ô đã chốt thì bỏ qua; chỉ số/breakdown mới thêm vẫn điền được ngày cũ
        $locked = $this->lockCache["metrics:{$source->id}"] ??= $this->lockedMetricDates($source);
        $now = now();
        $batch = [];
        $count = 0;

        foreach ($rows as $r) {
            if (isset($locked[$r['date'].'|'.$r['metric'].'|'.($r['dimension'] ?? '')])) {
                continue;
            }
            $dv = (string) ($r['dimension_value'] ?? '');
            $dim = (string) ($r['dimension'] ?? '');
            $batch[] = [
                'data_source_id' => $source->id,
                'date' => $r['date'],
                'metric' => $r['metric'],
                'dimension' => $dim,
                'dimension_value' => mb_substr($dv, 0, 512),
                'dimension_hash' => $dim === '' ? '' : md5($dv),
                'value' => round((float) $r['value'], 4),
                'is_final' => $this->isFinal($r['date']),
                'fetched_at' => $now,
            ];
            if (count($batch) >= 500) {
                $count += $this->flushMetrics($batch);
                $batch = [];
            }
        }

        return $count + $this->flushMetrics($batch);
    }

    /**
     * @param  iterable<array{date: string, query: string, clicks: int, impressions: int, ctr: float, position: float}>  $rows
     */
    public function writeGscQueries(DataSource $source, iterable $rows): int
    {
        $locked = $this->lockCache["gsc:{$source->id}"] ??= $this->lockedDates($source, 'gsc_queries_daily');
        $now = now();
        $batch = [];
        $count = 0;

        foreach ($rows as $r) {
            if (isset($locked[$r['date']])) {
                continue;
            }
            $batch[] = [
                'data_source_id' => $source->id,
                'date' => $r['date'],
                'query' => mb_substr($r['query'], 0, 512),
                'query_hash' => md5($r['query']),
                'clicks' => (int) $r['clicks'],
                'impressions' => (int) $r['impressions'],
                'ctr' => round((float) $r['ctr'], 6),
                'position' => round((float) $r['position'], 2),
                'is_final' => $this->isFinal($r['date']),
                'fetched_at' => $now,
            ];
            if (count($batch) >= 500) {
                $count += $this->flush('gsc_queries_daily', $batch, ['data_source_id', 'date', 'query_hash'], ['query', 'clicks', 'impressions', 'ctr', 'position', 'is_final', 'fetched_at']);
                $batch = [];
            }
        }

        return $count + $this->flush('gsc_queries_daily', $batch, ['data_source_id', 'date', 'query_hash'], ['query', 'clicks', 'impressions', 'ctr', 'position', 'is_final', 'fetched_at']);
    }

    /**
     * Xoá dữ liệu chưa chốt của một ngày/chiều trước khi ghi lại, để những giá trị
     * không còn xuất hiện (ví dụ trang đích rơi khỏi top) không bị lưu sót.
     */
    public function clearOpen(DataSource $source, string $table, string $from, string $to, array $where = []): void
    {
        DB::table($table)
            ->where('data_source_id', $source->id)
            ->whereBetween('date', [$from, $to])
            ->where('is_final', false)
            ->where($where)
            ->delete();
    }

    private function lockedMetricDates(DataSource $source): array
    {
        return DB::table('metrics_daily')
            ->where('data_source_id', $source->id)
            ->where('is_final', true)
            ->where('date', '>=', CarbonImmutable::today()->subDays(800)->format('Y-m-d'))
            ->distinct()
            ->get(['date', 'metric', 'dimension'])
            ->mapWithKeys(fn ($r) => [substr((string) $r->date, 0, 10).'|'.$r->metric.'|'.$r->dimension => true])
            ->all();
    }

    private function lockedDates(DataSource $source, string $table): array
    {
        return DB::table($table)
            ->where('data_source_id', $source->id)
            ->where('is_final', true)
            ->where('date', '>=', CarbonImmutable::today()->subDays(800)->format('Y-m-d'))
            ->distinct()
            ->pluck('date')
            ->map(fn ($d) => substr((string) $d, 0, 10))
            ->flip()
            ->all();
    }

    private function flushMetrics(array $batch): int
    {
        return $this->flush('metrics_daily', $batch,
            ['data_source_id', 'date', 'metric', 'dimension', 'dimension_hash'],
            ['dimension_value', 'value', 'is_final', 'fetched_at']);
    }

    private function flush(string $table, array $batch, array $unique, array $update): int
    {
        if (! $batch) {
            return 0;
        }
        DB::table($table)->upsert($batch, $unique, $update);

        return count($batch);
    }
}
