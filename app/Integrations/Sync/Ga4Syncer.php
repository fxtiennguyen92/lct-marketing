<?php

namespace App\Integrations\Sync;

use App\Integrations\Google\GoogleApi;
use App\Integrations\IntegrationException;
use App\Models\DataSource;
use Carbon\CarbonImmutable;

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
        $report = $this->google->ga4RunReport($source->connection, $source->external_id, [
            'dateRanges' => $range,
            'dimensions' => [['name' => 'date']],
            'metrics' => array_map(fn ($m) => ['name' => $m], $cfg['totals']),
            'limit' => 1000,
            'keepEmptyRows' => true,
        ]);
        $rows += $writer->writeMetrics($source, $this->flatten($report, $cfg['totals']));

        // Theo từng chiều phân tích
        foreach ($cfg['breakdowns'] as $dimension => $metrics) {
            try {
                $report = $this->google->ga4RunReport($source->connection, $source->external_id, [
                    'dateRanges' => $range,
                    'dimensions' => [['name' => 'date'], ['name' => $dimension]],
                    'metrics' => array_map(fn ($m) => ['name' => $m], $metrics),
                    'orderBys' => [['metric' => ['metricName' => $metrics[0]], 'desc' => true]],
                    'limit' => 100000,
                ]);
                $writer->clearOpen($source, 'metrics_daily', $from->format('Y-m-d'), $to->format('Y-m-d'), [['dimension', '=', $dimension]]);
                $rows += $writer->writeMetrics($source, $this->flatten($report, $metrics, $dimension, $cfg['breakdown_limit']));
            } catch (IntegrationException $e) {
                if ($e->needsReauth) {
                    throw $e;
                }
                $warnings[] = "GA4 {$dimension}: {$e->getMessage()}";
            }
        }

        return $rows;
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
