<?php

namespace App\Integrations\Sync;

use App\Integrations\Google\GoogleApi;
use App\Integrations\IntegrationException;
use App\Models\DataSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class Ga4Syncer implements Syncer
{
    public function __construct(private GoogleApi $google) {}

    public function latestAvailableDate(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }

    public function sync(DataSource $source, CarbonImmutable $from, CarbonImmutable $to, MetricWriter $writer, array &$warnings): int
    {
        $cfg = config('integrations.ga4');
        $range = [['startDate' => $from->format('Y-m-d'), 'endDate' => $to->format('Y-m-d')]];
        $rows = 0;

        // Tổng theo ngày
        $report = $this->google->ga4RunReport($source->external_id, [
            'dateRanges' => $range,
            'dimensions' => [['name' => 'date']],
            'metrics' => array_map(fn ($m) => ['name' => $m], $cfg['totals']),
            'limit' => 1000,
            'keepEmptyRows' => true,
        ]);
        $rows += $writer->writeMetrics($source, $this->flatten($report, $cfg['totals']));

        // Theo từng chiều phân tích. Chiều mới thêm (nguồn chưa có dòng nào) được lấy lùi đủ backfill_days,
        // để widget mới có ngay lịch sử thay vì chỉ có vài ngày gần nhất
        foreach ($cfg['breakdowns'] as $dimension => $metrics) {
            $bFrom = $this->isNewDimension($source, $dimension)
                ? $from->min(CarbonImmutable::today()->subDays(config('integrations.backfill_days')))
                : $from;
            $bRange = [['startDate' => $bFrom->format('Y-m-d'), 'endDate' => $to->format('Y-m-d')]];
            $rows += $this->breakdown($source, $bRange, $bFrom, $to, $writer, $warnings, $dimension, $dimension, $metrics, $cfg['breakdown_limit']);
        }

        // Riêng traffic từ trợ lý AI: cùng các chiều nhưng chỉ lấy phiên từ AI, lưu dưới tên chiều riêng
        if ($ai = $cfg['ai'] ?? null) {
            foreach ($ai['breakdowns'] as $storeAs => $b) {
                $rows += $this->breakdown($source, $range, $from, $to, $writer, $warnings, $b['dimension'], $storeAs, $b['metrics'], $cfg['breakdown_limit'], $this->aiFilter($ai));
            }
        }

        return $rows;
    }

    private function breakdown(DataSource $source, array $range, CarbonImmutable $from, CarbonImmutable $to, MetricWriter $writer, array &$warnings,
        string $dimension, string $storeAs, array $metrics, int $limit, ?array $filter = null): int
    {
        try {
            $report = $this->google->ga4RunReport($source->external_id, array_filter([
                'dateRanges' => $range,
                'dimensions' => [['name' => 'date'], ['name' => $dimension]],
                'metrics' => array_map(fn ($m) => ['name' => $m], $metrics),
                'dimensionFilter' => $filter,
                'orderBys' => [['metric' => ['metricName' => $metrics[0]], 'desc' => true]],
                'limit' => 100000,
            ]));
            $writer->clearOpen($source, 'metrics_daily', $from->format('Y-m-d'), $to->format('Y-m-d'), [['dimension', '=', $storeAs]]);

            return $writer->writeMetrics($source, $this->flatten($report, $metrics, $storeAs, $limit));
        } catch (IntegrationException $e) {
            if ($e->needsReauth) {
                throw $e;
            }
            $warnings[] = "GA4 {$storeAs}: {$e->getMessage()}";

            return 0;
        }
    }

    private function isNewDimension(DataSource $source, string $dimension): bool
    {
        return ! DB::table('metrics_daily')->where('data_source_id', $source->id)->where('dimension', $dimension)->exists();
    }

    /** Phiên thuộc kênh AI Assistant của GA4, hoặc có nguồn khớp danh sách nền tảng AI. */
    private function aiFilter(array $ai): array
    {
        return ['orGroup' => ['expressions' => [
            ['filter' => ['fieldName' => 'sessionDefaultChannelGroup', 'stringFilter' => ['matchType' => 'EXACT', 'value' => $ai['channel']]]],
            ['filter' => ['fieldName' => 'sessionSource', 'stringFilter' => ['matchType' => 'PARTIAL_REGEXP', 'value' => $ai['source_pattern'], 'caseSensitive' => false]]],
        ]]];
    }

    private function flatten(array $report, array $metrics, string $dimension = '', int $perDayLimit = PHP_INT_MAX): \Generator
    {
        $perDay = [];
        foreach ($report['rows'] ?? [] as $row) {
            $d = $row['dimensionValues'][0]['value'];
            $date = substr($d, 0, 4).'-'.substr($d, 4, 2).'-'.substr($d, 6, 2);
            if ($dimension !== '') {
                $perDay[$date] = ($perDay[$date] ?? 0) + 1;
                if ($perDay[$date] > $perDayLimit) {
                    continue;
                }
            }
            foreach ($metrics as $i => $metric) {
                yield [
                    'date' => $date,
                    'metric' => $metric,
                    'value' => (float) ($row['metricValues'][$i]['value'] ?? 0),
                    'dimension' => $dimension,
                    'dimension_value' => $dimension !== '' ? ($row['dimensionValues'][1]['value'] ?? '') : '',
                ];
            }
        }
    }
}
