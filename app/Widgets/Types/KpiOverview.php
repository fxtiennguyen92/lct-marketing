<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\BaseWidget;

class KpiOverview extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $prev = $range->previous();
        $items = [];
        // Dashboard kênh: chỉ các nguồn của kênh (WidgetController truyền vào settings.providers)
        $only = $settings['providers'] ?? null;
        $use = fn (Provider $p) => $only === null || in_array($p->value, $only, true);

        if ($use(Provider::Ga4) && $ga = $this->source($company, Provider::Ga4)) {
            foreach ([['sessions', 'Phiên truy cập'], ['keyEvents', 'Chuyển đổi']] as [$metric, $label]) {
                $items[] = $this->item($label, 'ga4', 'number',
                    $this->metrics->sum($ga, $metric, $range),
                    $prev ? $this->metrics->sum($ga, $metric, $prev) : null,
                    $this->metrics->series($ga, $metric, $range));
            }
            $er = M::safeDiv($this->metrics->sum($ga, 'engagedSessions', $range), $this->metrics->sum($ga, 'sessions', $range));
            $erPrev = $prev ? M::safeDiv($this->metrics->sum($ga, 'engagedSessions', $prev), $this->metrics->sum($ga, 'sessions', $prev)) : null;
            $items[] = $this->item('Tỷ lệ tương tác', 'ga4', 'percent', $er, $erPrev, [], points: true);
        }

        if ($use(Provider::Gsc) && $gsc = $this->source($company, Provider::Gsc)) {
            $items[] = $this->item('Lượt nhấp tự nhiên', 'gsc', 'number',
                $this->metrics->sum($gsc, 'clicks', $range),
                $prev ? $this->metrics->sum($gsc, 'clicks', $prev) : null,
                $this->metrics->series($gsc, 'clicks', $range));
            $items[] = $this->item('Lượt hiển thị Google', 'gsc', 'number',
                $this->metrics->sum($gsc, 'impressions', $range),
                $prev ? $this->metrics->sum($gsc, 'impressions', $prev) : null,
                $this->metrics->series($gsc, 'impressions', $range));
        }

        if ($use(Provider::GoogleAds) && $ads = $this->source($company, Provider::GoogleAds)) {
            $currency = ($ads->meta['currency'] ?? null) ? ' ('.$ads->meta['currency'].')' : '';
            $items[] = $this->item('Chi phí Ads'.$currency, 'google_ads', 'money',
                $this->metrics->sum($ads, 'cost', $range),
                $prev ? $this->metrics->sum($ads, 'cost', $prev) : null,
                $this->metrics->series($ads, 'cost', $range));
            $items[] = $this->item('Chuyển đổi từ Ads', 'google_ads', 'decimal',
                $this->metrics->sum($ads, 'conversions', $range),
                $prev ? $this->metrics->sum($ads, 'conversions', $prev) : null,
                $this->metrics->series($ads, 'conversions', $range));
            $cpa = fn ($r) => M::safeDiv($this->metrics->sum($ads, 'cost', $r), $this->metrics->sum($ads, 'conversions', $r));
            $items[] = $this->item('CPA Google Ads', 'google_ads', 'money', $cpa($range), $prev ? $cpa($prev) : null, [], invert: true);
        }

        if ($use(Provider::Facebook) && $fb = $this->source($company, Provider::Facebook)) {
            $items[] = $this->item('Lượt xem Facebook', 'facebook', 'number',
                $this->metrics->sum($fb, 'page_media_view', $range),
                $prev ? $this->metrics->sum($fb, 'page_media_view', $prev) : null,
                $this->metrics->series($fb, 'page_media_view', $range));
            $net = fn ($r) => $this->metrics->sum($fb, 'page_daily_follows_unique', $r) - $this->metrics->sum($fb, 'page_daily_unfollows_unique', $r);
            $items[] = $this->item('Theo dõi mới (ròng)', 'facebook', 'number', $net($range), $prev ? $net($prev) : null, []);
        }

        if ($use(Provider::Instagram) && $ig = $this->source($company, Provider::Instagram)) {
            $items[] = $this->item('Lượt xem Instagram', 'instagram', 'number',
                $this->metrics->sum($ig, 'views', $range),
                $prev ? $this->metrics->sum($ig, 'views', $prev) : null,
                $this->metrics->series($ig, 'views', $range));
        }

        if (! $items) {
            return $this->empty('Chưa có nguồn dữ liệu nào được kết nối.');
        }

        // Gom theo nguồn: mỗi nhóm một khối có tiêu đề (GA4, Search Console, Google Ads…), giữ thứ tự ở trên
        $groups = [];
        foreach (array_unique(array_column($items, 'source')) as $source) {
            $provider = Provider::from($source);
            $groups[] = ['source' => $source, 'label' => $provider->label(), 'icon' => $provider->icon()];
        }

        return ['kind' => 'kpis', 'items' => $items, 'groups' => $groups];
    }

    private function item(string $label, string $source, string $format, ?float $current, ?float $previous, array $spark, bool $points = false, bool $invert = false): array
    {
        return [
            'invert' => $invert,
            'label' => $label,
            'source' => $source,
            'format' => $format,
            'value' => $current,
            'previous' => $previous,
            // Với tỷ lệ (%), thay đổi tính bằng điểm % thay vì % tương đối
            'delta' => $points
                ? ($current !== null && $previous !== null ? round(($current - $previous) * 100, 1) : null)
                : M::delta($current, $previous),
            'delta_unit' => $points ? 'pt' : '%',
            'spark' => array_values($spark),
        ];
    }
}
