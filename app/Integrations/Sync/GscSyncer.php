<?php

namespace App\Integrations\Sync;

use App\Integrations\Google\GoogleApi;
use App\Models\DataSource;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class GscSyncer implements Syncer
{
    public function __construct(private GoogleApi $google) {}

    public function latestAvailableDate(): CarbonImmutable
    {
        return CarbonImmutable::today()->subDays(config('integrations.gsc.lag_days', 2));
    }

    public function sync(DataSource $source, CarbonImmutable $from, CarbonImmutable $to, MetricWriter $writer, array &$warnings): int
    {
        $cfg = config('integrations.gsc');
        $site = $source->external_id;
        $rows = 0;

        // Tổng theo ngày. dataState=all để lấy cả dữ liệu mới chưa chốt (sẽ ghi đè sau).
        $totals = $this->google->gscQuery($source->connection, $site, [
            'startDate' => $from->format('Y-m-d'),
            'endDate' => $to->format('Y-m-d'),
            'dimensions' => ['date'],
            'rowLimit' => 25000,
            'dataState' => 'all',
        ]);
        $rows += $writer->writeMetrics($source, (function () use ($totals) {
            foreach ($totals as $r) {
                $date = $r['keys'][0];
                foreach (['clicks', 'impressions', 'ctr', 'position'] as $m) {
                    yield ['date' => $date, 'metric' => $m, 'value' => $r[$m] ?? 0];
                }
            }
        })());

        // Theo truy vấn và theo trang: từng ngày một để giữ đúng số liệu ngày
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $d = $day->format('Y-m-d');
            if ($writer->isFinal($d) && $this->alreadyFinal($source, $d)) {
                continue;
            }

            $queries = $this->paged($source, $site, $d, ['query'], $cfg['query_row_limit']);
            $writer->clearOpen($source, 'gsc_queries_daily', $d, $d);
            $rows += $writer->writeGscQueries($source, (function () use ($queries, $d) {
                foreach ($queries as $r) {
                    yield ['date' => $d, 'query' => $r['keys'][0], 'clicks' => $r['clicks'], 'impressions' => $r['impressions'], 'ctr' => $r['ctr'], 'position' => $r['position']];
                }
            })());

            $pages = $this->paged($source, $site, $d, ['page'], $cfg['page_row_limit']);
            $writer->clearOpen($source, 'metrics_daily', $d, $d, [['dimension', '=', 'page']]);
            $rows += $writer->writeMetrics($source, (function () use ($pages, $d) {
                foreach ($pages as $r) {
                    foreach (['clicks', 'impressions'] as $m) {
                        yield ['date' => $d, 'metric' => $m, 'value' => $r[$m], 'dimension' => 'page', 'dimension_value' => $r['keys'][0]];
                    }
                }
            })());
        }

        return $rows;
    }

    private function paged(DataSource $source, string $site, string $date, array $dimensions, int $limit): array
    {
        $out = [];
        $start = 0;
        do {
            $batch = $this->google->gscQuery($source->connection, $site, [
                'startDate' => $date,
                'endDate' => $date,
                'dimensions' => $dimensions,
                'rowLimit' => min(25000, $limit - $start),
                'startRow' => $start,
                'dataState' => 'all',
            ]);
            $out = array_merge($out, $batch);
            $start += count($batch);
        } while (count($batch) > 0 && $start < $limit && count($batch) === min(25000, $limit));

        return $out;
    }

    private function alreadyFinal(DataSource $source, string $date): bool
    {
        return DB::table('gsc_queries_daily')->where('data_source_id', $source->id)->where('date', $date)->where('is_final', true)->exists();
    }
}
