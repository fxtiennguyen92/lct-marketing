<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Widgets\BaseWidget;

class Ga4Channels extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Ga4);
        $rows = $this->metrics->breakdown($src, 'sessionDefaultChannelGroup', ['sessions', 'keyEvents'], $range);
        if (! $rows) {
            return $this->empty();
        }

        $totalSessions = array_sum(array_column($rows, 'sessions')) ?: 1;
        $totalConv = array_sum(array_column($rows, 'keyEvents')) ?: 1;
        uasort($rows, fn ($a, $b) => ($b['sessions'] ?? 0) <=> ($a['sessions'] ?? 0));
        $rows = array_slice($rows, 0, 8, true);

        return [
            'kind' => 'bar',
            'horizontal' => true,
            'format' => 'percent',
            'categories' => array_keys($rows),
            'series' => [
                ['name' => 'Tỷ trọng phiên', 'data' => array_map(fn ($r) => round(($r['sessions'] ?? 0) / $totalSessions, 4), array_values($rows))],
                ['name' => 'Tỷ trọng chuyển đổi', 'data' => array_map(fn ($r) => round(($r['keyEvents'] ?? 0) / $totalConv, 4), array_values($rows))],
            ],
            'note' => 'Kênh có tỷ trọng chuyển đổi cao hơn tỷ trọng phiên là kênh mang khách chất lượng.',
        ];
    }
}
