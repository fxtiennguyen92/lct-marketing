<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\GscQueries;
use App\Widgets\BaseWidget;

class GscOpportunities extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Gsc);
        $queries = app(GscQueries::class)->aggregate($src, $range);
        if (! $queries) {
            return $this->empty();
        }

        $minImpressions = max(20, (int) round($range->days() * 2));
        $rows = [];
        foreach ($queries as $query => $q) {
            if ($q['position'] < 3.5 || $q['position'] > 15 || $q['impressions'] < $minImpressions) {
                continue;
            }
            // Lượt nhấp có thể có thêm nếu lên top 3
            $potential = (int) max(0, round($q['impressions'] * GscQueries::expectedCtr(3) - $q['clicks']));
            if ($potential <= 0) {
                continue;
            }
            $rows[] = ['query' => $query] + $q + ['potential' => $potential];
        }
        usort($rows, fn ($a, $b) => $b['potential'] <=> $a['potential']);

        if (! $rows) {
            return $this->empty('Không có từ khóa nào ở vị trí 4–15 đủ lượt hiển thị.');
        }

        return [
            'kind' => 'table',
            'columns' => [
                ['key' => 'query', 'label' => 'Truy vấn'],
                ['key' => 'impressions', 'label' => 'Hiển thị', 'format' => 'number', 'align' => 'right'],
                ['key' => 'ctr', 'label' => 'CTR', 'format' => 'percent', 'align' => 'right'],
                ['key' => 'position', 'label' => 'Vị trí', 'format' => 'position', 'align' => 'right'],
                ['key' => 'potential', 'label' => 'Nhấp tiềm năng', 'format' => 'number', 'align' => 'right', 'bar' => true],
            ],
            'rows' => array_slice($rows, 0, $this->limit($settings, 25)),
            'note' => 'Nhấp tiềm năng: ước lượng thêm nếu truy vấn lên top 3.',
        ];
    }

    public function detailChart(Company $company, DateRange $range, array $settings = []): array
    {
        $data = $this->data($company, $range, ['detail' => true] + $settings);

        return $data['kind'] === 'table'
            ? $this->topBars($data['rows'], 'query', ['clicks' => 'Lượt nhấp hiện tại', 'potential' => 'Nhấp tiềm năng'], extra: ['note' => '10 truy vấn có nhiều lượt nhấp tiềm năng nhất nếu lên top 3.'])
            : $data;
    }
}
