<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Widgets\BaseWidget;

/**
 * So sánh trung bình 7 ngày cuối kỳ với trung bình 28 ngày trước đó.
 * Đánh dấu khi lệch quá 2 độ lệch chuẩn và quá 15%.
 */
class Anomalies extends BaseWidget
{
    private const WATCH = [
        [Provider::Ga4, 'sessions', 'Phiên truy cập'],
        [Provider::Ga4, 'keyEvents', 'Chuyển đổi'],
        [Provider::Gsc, 'clicks', 'Lượt nhấp tự nhiên'],
        [Provider::Gsc, 'impressions', 'Lượt hiển thị Google'],
        [Provider::Facebook, 'page_media_view', 'Lượt xem Facebook'],
        [Provider::Facebook, 'page_post_engagements', 'Tương tác Facebook'],
        [Provider::Instagram, 'views', 'Lượt xem Instagram'],
    ];

    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $recent = new DateRange($range->to->subDays(6), $range->to, 'none');
        $base = new DateRange($range->to->subDays(34), $range->to->subDays(7), 'none');
        $items = [];
        $checked = 0;

        foreach (self::WATCH as [$provider, $metric, $label]) {
            $src = $this->source($company, $provider);
            if (! $src) {
                continue;
            }
            $baseVals = array_values(array_filter($this->metrics->series($src, $metric, $base), fn ($v) => $v !== null));
            $recentVals = array_values(array_filter($this->metrics->series($src, $metric, $recent), fn ($v) => $v !== null));
            if (count($baseVals) < 14 || count($recentVals) < 3) {
                continue;
            }
            $checked++;

            $mean = array_sum($baseVals) / count($baseVals);
            $std = sqrt(array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $baseVals)) / count($baseVals));
            $recentMean = array_sum($recentVals) / count($recentVals);
            if ($mean <= 0) {
                continue;
            }
            $change = ($recentMean - $mean) / $mean * 100;
            $z = $std > 0 ? ($recentMean - $mean) / ($std / sqrt(count($recentVals))) : 0;

            if (abs($change) >= 15 && abs($z) >= 2) {
                $items[] = [
                    'title' => $label,
                    'source' => $provider->value,
                    'delta' => round($change, 1),
                    'tone' => $change > 0 ? 'success' : 'danger',
                    'detail' => sprintf('TB 7 ngày: %s/ngày, bình thường: %s/ngày',
                        number_format($recentMean, 0, ',', '.'), number_format($mean, 0, ',', '.')),
                ];
            }
        }

        if (! $checked) {
            return $this->empty('Cần ít nhất 5 tuần dữ liệu để phát hiện bất thường.');
        }

        usort($items, fn ($a, $b) => abs($b['delta']) <=> abs($a['delta']));

        return [
            'kind' => 'list',
            'items' => $items,
            'empty_message' => 'Không có biến động bất thường trong 7 ngày gần nhất.',
            'note' => 'So sánh 7 ngày cuối kỳ với 28 ngày trước đó.',
        ];
    }
}
