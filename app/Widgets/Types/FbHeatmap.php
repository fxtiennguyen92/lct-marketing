<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\PostMetrics;
use App\Widgets\BaseWidget;
use Carbon\CarbonImmutable;

class FbHeatmap extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Facebook);
        // Heatmap cần đủ mẫu: luôn lấy tối thiểu 90 ngày
        $wide = $range->days() >= 90 ? $range : DateRange::preset('90d');
        $posts = app(PostMetrics::class)->latest($src, $wide);
        if (count($posts) < 5) {
            return $this->empty('Cần ít nhất 5 bài đăng trong 90 ngày để phân tích giờ đăng.');
        }

        // Gộp theo khung 3 giờ để đủ mẫu
        $slots = ['0–3h', '3–6h', '6–9h', '9–12h', '12–15h', '15–18h', '18–21h', '21–24h'];
        $days = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];
        $acc = [];
        foreach ($posts as $p) {
            if (! $p['published_at'] || $p['rate'] === null) {
                continue;
            }
            $dt = CarbonImmutable::parse($p['published_at'])->setTimezone(config('app.timezone'));
            $d = $dt->dayOfWeekIso - 1;
            $s = intdiv($dt->hour, 3);
            $acc[$d][$s][] = $p['rate'];
        }

        $data = [];
        foreach ($acc as $d => $bySlot) {
            foreach ($bySlot as $s => $rates) {
                $data[] = [$s, $d, round(array_sum($rates) / count($rates), 4), count($rates)];
            }
        }

        return [
            'kind' => 'heatmap',
            'x' => $slots,
            'y' => $days,
            'data' => $data,
            'format' => 'percent',
            'note' => 'Tỷ lệ tương tác trung bình (tương tác ÷ lượt xem) của bài đăng trong 90 ngày, theo giờ Việt Nam.',
        ];
    }
}
