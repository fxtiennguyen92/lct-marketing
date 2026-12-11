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
        [Provider::GoogleAds, 'clicks', 'Click Google Ads'],
        [Provider::GoogleAds, 'conversions', 'Chuyển đổi Google Ads'],
        [Provider::Facebook, 'page_media_view', 'Lượt xem Facebook'],
        [Provider::Facebook, 'page_post_engagements', 'Tương tác Facebook'],
        [Provider::Instagram, 'views', 'Lượt xem Instagram'],
    ];

    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $rows = $this->measure($company, $range, $settings['providers'] ?? null);
        if ($rows === null) {
            return $this->empty('Cần ít nhất 5 tuần dữ liệu để phát hiện bất thường.');
        }

        $items = [];
        foreach (array_filter($rows, fn ($r) => $r['flagged']) as $r) {
            $items[] = [
                'title' => $r['label'],
                'source' => $r['source'],
                'delta' => $r['change'],
                'tone' => $r['change'] > 0 ? 'success' : 'danger',
                'detail' => sprintf('TB 7 ngày: %s/ngày, bình thường: %s/ngày',
                    number_format($r['recent'], 0, ',', '.'), number_format($r['baseline'], 0, ',', '.')),
            ];
        }
        usort($items, fn ($a, $b) => abs($b['delta']) <=> abs($a['delta']));

        return [
            'kind' => 'list',
            'items' => $items,
            'empty_message' => 'Không có biến động bất thường trong 7 ngày gần nhất.',
            'note' => 'So sánh 7 ngày cuối kỳ với 28 ngày trước đó.',
        ];
    }

    /** Trang chi tiết: mức thay đổi của mọi chỉ số đang theo dõi, chỉ số bất thường được tô màu. */
    public function detailChart(Company $company, DateRange $range, array $settings = []): array
    {
        $rows = $this->measure($company, $range, $settings['providers'] ?? null);
        if ($rows === null) {
            return $this->empty('Cần ít nhất 5 tuần dữ liệu để phát hiện bất thường.');
        }

        return [
            'kind' => 'bar',
            'horizontal' => true,
            'format' => 'percent',
            'label_width' => 180,
            'signed' => true,
            'highlight' => array_map(fn ($r) => $r['flagged'], $rows),
            'categories' => array_map(fn ($r) => $r['label'], $rows),
            'series' => [[
                'name' => 'Thay đổi so với bình thường',
                'data' => array_map(fn ($r) => round($r['change'] / 100, 4), $rows),
            ]],
            'note' => 'Thanh có màu là biến động bất thường (lệch hơn 15% và vượt 2 độ lệch chuẩn). Thanh xám là dao động bình thường.',
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $rows = $this->measure($company, $range, $settings['providers'] ?? null) ?? [];

        return [[
            'title' => 'Chỉ số theo dõi',
            'columns' => [
                ['key' => 'label', 'label' => 'Chỉ số', 'format' => 'text'],
                ['key' => 'recent', 'label' => 'TB 7 ngày gần nhất', 'format' => 'number', 'align' => 'right'],
                ['key' => 'baseline', 'label' => 'TB 28 ngày trước đó', 'format' => 'number', 'align' => 'right'],
                ['key' => 'change', 'label' => 'Thay đổi', 'format' => 'percent', 'align' => 'right'],
                ['key' => 'z', 'label' => 'Độ lệch (z)', 'format' => 'decimal', 'align' => 'right', 'hidden' => true],
                ['key' => 'status', 'label' => 'Đánh giá', 'format' => 'text'],
            ],
            'rows' => array_map(fn ($r) => [
                'label' => $r['label'],
                'recent' => round($r['recent'], 1),
                'baseline' => round($r['baseline'], 1),
                'change' => round($r['change'] / 100, 4),
                'z' => round($r['z'], 2),
                'status' => $r['flagged'] ? ($r['change'] > 0 ? 'Tăng bất thường' : 'Giảm bất thường') : 'Bình thường',
            ], $rows),
        ]];
    }

    /**
     * Đo mọi chỉ số có đủ dữ liệu. Trả về null nếu không chỉ số nào đủ dữ liệu.
     *
     * @return list<array{label: string, source: string, recent: float, baseline: float, change: float, z: float, flagged: bool}>|null
     */
    private function measure(Company $company, DateRange $range, ?array $only = null): ?array
    {
        $recent = new DateRange($range->to->subDays(6), $range->to, 'none');
        $base = new DateRange($range->to->subDays(34), $range->to->subDays(7), 'none');
        $rows = [];
        $checked = 0;

        foreach (self::WATCH as [$provider, $metric, $label]) {
            // Dashboard kênh: chỉ xét nguồn của kênh
            if ($only !== null && ! in_array($provider->value, $only, true)) {
                continue;
            }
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

            $rows[] = [
                'label' => $label,
                'source' => $provider->value,
                'recent' => $recentMean,
                'baseline' => $mean,
                'change' => round($change, 1),
                'z' => $z,
                'flagged' => abs($change) >= 15 && abs($z) >= 2,
            ];
        }

        return $checked ? $rows : null;
    }
}
