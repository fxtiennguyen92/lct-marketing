<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\GscQueries;
use App\Widgets\BaseWidget;

class GscMovers extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Gsc);
        $prevRange = $range->previous() ?? DateRange::preset('28d')->previous();
        $gsc = app(GscQueries::class);
        $cur = $gsc->aggregate($src, $range);
        $prev = $gsc->aggregate($src, $prevRange);
        if (! $cur && ! $prev) {
            return $this->empty();
        }

        $rows = [];
        foreach (array_unique(array_merge(array_keys($cur), array_keys($prev))) as $query) {
            $c = $cur[$query] ?? ['clicks' => 0, 'position' => null];
            $p = $prev[$query] ?? ['clicks' => 0, 'position' => null];
            $diff = $c['clicks'] - $p['clicks'];
            if ($diff === 0) {
                continue;
            }
            $rows[] = [
                'query' => (string) $query,
                'clicks' => $c['clicks'],
                'change' => $diff,
                'position' => $c['position'] ?: null,
                'position_change' => ($c['position'] && $p['position']) ? round($p['position'] - $c['position'], 1) : null,
            ];
        }
        usort($rows, fn ($a, $b) => abs($b['change']) <=> abs($a['change']));

        return [
            'kind' => 'table',
            'columns' => [
                ['key' => 'query', 'label' => 'Truy vấn'],
                ['key' => 'clicks', 'label' => 'Lượt nhấp', 'format' => 'number', 'align' => 'right'],
                ['key' => 'change', 'label' => 'Thay đổi', 'format' => 'signed', 'align' => 'right'],
                ['key' => 'position', 'label' => 'Vị trí', 'format' => 'position', 'align' => 'right'],
                ['key' => 'position_change', 'label' => '± Vị trí', 'format' => 'signed_decimal', 'align' => 'right'],
            ],
            'rows' => array_slice($rows, 0, $this->limit($settings, 25)),
        ];
    }

    public function detailChart(Company $company, DateRange $range, array $settings = []): array
    {
        $data = $this->data($company, $range, ['detail' => true] + $settings);

        return $data['kind'] === 'table'
            ? $this->topBars($data['rows'], 'query', ['change' => 'Thay đổi lượt nhấp'], top: 15, extra: ['signed' => true, 'note' => '15 truy vấn tăng/giảm lượt nhấp nhiều nhất so với kỳ trước.'])
            : $data;
    }
}
