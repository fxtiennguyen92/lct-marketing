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
        $rows = $this->top($rows, $this->limit($settings, 8));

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

    /**
     * N kênh nhiều phiên nhất, nhưng luôn giữ kênh AI Assistant (thường nhỏ, dễ bị cắt)
     * bằng cách thay kênh cuối cùng trong top.
     */
    private function top(array $rows, int $n): array
    {
        $top = array_slice($rows, 0, $n, true);
        $ai = config('integrations.ga4.ai.channel');
        if ($ai && isset($rows[$ai]) && ! isset($top[$ai]) && $n > 1) {
            $top = array_slice($top, 0, $n - 1, true) + [$ai => $rows[$ai]];
        }

        return $top;
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Ga4);
        $rows = $this->metrics->breakdown($src, 'sessionDefaultChannelGroup', ['sessions', 'engagedSessions', 'keyEvents'], $range);
        $totalS = array_sum(array_column($rows, 'sessions')) ?: 1;
        $totalC = array_sum(array_column($rows, 'keyEvents')) ?: 1;
        $out = [];
        foreach ($rows as $channel => $m) {
            $s = $m['sessions'] ?? 0;
            $c = $m['keyEvents'] ?? 0;
            $out[] = [
                'channel' => $channel === '' ? '(không xác định)' : $channel,
                'sessions' => $s,
                'session_share' => $s / $totalS,
                'engaged' => $m['engagedSessions'] ?? null,
                'engagement_rate' => $s ? ($m['engagedSessions'] ?? 0) / $s : null,
                'conversions' => $c,
                'conversion_share' => $c / $totalC,
                'conversion_rate' => $s ? $c / $s : null,
            ];
        }
        usort($out, fn ($a, $b) => $b['sessions'] <=> $a['sessions']);

        return [[
            'title' => 'Hiệu quả theo kênh',
            'columns' => [
                ['key' => 'channel', 'label' => 'Kênh', 'format' => 'text'],
                ['key' => 'sessions', 'label' => 'Phiên', 'format' => 'number', 'align' => 'right'],
                ['key' => 'session_share', 'label' => 'Tỷ trọng phiên', 'format' => 'percent', 'align' => 'right'],
                ['key' => 'engaged', 'label' => 'Phiên có tương tác', 'format' => 'number', 'align' => 'right', 'hidden' => true],
                ['key' => 'engagement_rate', 'label' => 'Tỷ lệ tương tác', 'format' => 'percent', 'align' => 'right'],
                ['key' => 'conversions', 'label' => 'Chuyển đổi', 'format' => 'number', 'align' => 'right'],
                ['key' => 'conversion_share', 'label' => 'Tỷ trọng chuyển đổi', 'format' => 'percent', 'align' => 'right'],
                ['key' => 'conversion_rate', 'label' => 'Tỷ lệ chuyển đổi', 'format' => 'percent', 'align' => 'right'],
            ],
            'rows' => $out,
        ]];
    }
}
