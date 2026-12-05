<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\BaseWidget;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Giờ truy cập hiệu quả: tỷ lệ chuyển đổi (hoặc số phiên TB) theo thứ trong tuần × khung 3 giờ.
 * Giờ theo múi giờ cài trong property GA4 của khách.
 */
class Ga4Hours extends BaseWidget
{
    private const SLOTS = ['0–3h', '3–6h', '6–9h', '9–12h', '12–15h', '15–18h', '18–21h', '21–24h'];

    private const DAYS = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

    /** Khung giờ có ít phiên hơn mức này (tính trên cả kỳ) không xét "chuyển đổi tốt nhất" vì dễ nhiễu. */
    private const MIN_SESSIONS = 30;

    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Ga4);
        // Cần đủ mẫu: tối thiểu 28 ngày
        $wide = $range->days() >= 28 ? $range : DateRange::preset('1m');
        $cells = $this->cells($src, $wide);
        if (! $cells) {
            return $this->empty('Chưa có số liệu theo giờ. Số liệu sẽ có sau lần đồng bộ GA4 tới.');
        }

        $totalConv = array_sum(array_map(fn ($c) => $c[2]['conversions'], $cells));
        $byRate = $totalConv > 0;
        $data = [];
        foreach ($cells as [$s, $d, $c]) {
            $data[] = [$s, $d, $byRate ? round((float) M::safeDiv($c['conversions'], $c['sessions']), 4) : round($c['sessions'] / max(1, $c['weeks']), 1), (int) $c['sessions']];
        }

        $busiest = collect($cells)->sortByDesc(fn ($c) => $c[2]['sessions'] / max(1, $c[2]['weeks']))->first();
        $best = collect($cells)->filter(fn ($c) => $c[2]['sessions'] >= self::MIN_SESSIONS)
            ->sortByDesc(fn ($c) => M::safeDiv($c[2]['conversions'], $c[2]['sessions']))->first();
        $label = fn ($c) => self::DAYS[$c[1]].' '.self::SLOTS[$c[0]];

        $note = 'Đông khách nhất: '.$label($busiest).'.';
        if ($byRate && $best) {
            $note .= ' Tỷ lệ chuyển đổi cao nhất: '.$label($best).' ('.number_format(M::safeDiv($best[2]['conversions'], $best[2]['sessions']) * 100, 1, ',', '.').'%).';
        }
        $note .= ' '.($wide === $range ? '' : 'Tính trên 28 ngày gần nhất. ').'Giờ theo múi giờ cài trong GA4.';

        return [
            'kind' => 'heatmap',
            'x' => self::SLOTS,
            'y' => self::DAYS,
            'data' => $data,
            'format' => $byRate ? 'percent' : 'decimal',
            'value_label' => $byRate ? 'Tỷ lệ chuyển đổi' : 'Phiên TB mỗi tuần',
            'count_label' => 'phiên',
            'table_title' => 'Theo ngày và khung giờ',
            'note' => $note,
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Ga4);
        $wide = $range->days() >= 28 ? $range : DateRange::preset('1m');
        $rows = [];
        foreach ($this->cells($src, $wide) as [$s, $d, $c]) {
            $rows[] = [
                'day' => self::DAYS[$d], 'slot' => self::SLOTS[$s], 'order' => $d * 10 + $s,
                'sessions' => $c['sessions'],
                'avg' => round($c['sessions'] / max(1, $c['weeks']), 1),
                'engagement_rate' => M::safeDiv($c['engaged'], $c['sessions']),
                'conversions' => $c['conversions'],
                'conversion_rate' => M::safeDiv($c['conversions'], $c['sessions']),
            ];
        }
        usort($rows, fn ($a, $b) => $a['order'] <=> $b['order']);

        return [['title' => 'Theo ngày và khung giờ', 'columns' => [
            ['key' => 'day', 'label' => 'Ngày trong tuần', 'format' => 'text'],
            ['key' => 'slot', 'label' => 'Khung giờ', 'format' => 'text'],
            ['key' => 'sessions', 'label' => 'Phiên', 'format' => 'number', 'align' => 'right'],
            ['key' => 'avg', 'label' => 'Phiên TB mỗi tuần', 'format' => 'decimal', 'align' => 'right'],
            ['key' => 'engagement_rate', 'label' => 'Tỷ lệ tương tác', 'format' => 'percent', 'align' => 'right'],
            ['key' => 'conversions', 'label' => 'Chuyển đổi', 'format' => 'number', 'align' => 'right'],
            ['key' => 'conversion_rate', 'label' => 'Tỷ lệ chuyển đổi', 'format' => 'percent', 'align' => 'right'],
        ], 'rows' => array_map(fn ($r) => array_diff_key($r, ['order' => 1]), $rows)]];
    }

    /**
     * Cộng theo (khung 3 giờ, thứ). weeks = số lần thứ đó xuất hiện trong kỳ, để tính trung bình mỗi tuần.
     *
     * @return list<array{0: int, 1: int, 2: array{sessions: float, engaged: float, conversions: float, weeks: int}}>
     */
    private function cells($src, DateRange $range): array
    {
        $rows = DB::table('metrics_daily')
            ->where('data_source_id', $src->id)
            ->where('dimension', 'hour')
            ->whereIn('metric', ['sessions', 'engagedSessions', 'keyEvents'])
            ->whereBetween('date', [$range->fromString(), $range->toString()])
            ->get(['date', 'metric', 'dimension_value', 'value']);
        if ($rows->isEmpty()) {
            return [];
        }

        $weeks = array_fill(0, 7, 0);
        foreach ($rows->pluck('date')->map(fn ($d) => substr((string) $d, 0, 10))->unique() as $date) {
            $weeks[CarbonImmutable::parse($date)->dayOfWeekIso - 1]++;
        }

        $key = ['sessions' => 'sessions', 'engagedSessions' => 'engaged', 'keyEvents' => 'conversions'];
        $acc = [];
        foreach ($rows as $r) {
            $d = CarbonImmutable::parse(substr((string) $r->date, 0, 10))->dayOfWeekIso - 1;
            $s = intdiv((int) $r->dimension_value, 3);
            $acc[$d][$s] ??= ['sessions' => 0.0, 'engaged' => 0.0, 'conversions' => 0.0, 'weeks' => $weeks[$d]];
            $acc[$d][$s][$key[$r->metric]] += (float) $r->value;
        }

        $out = [];
        foreach ($acc as $d => $bySlot) {
            foreach ($bySlot as $s => $c) {
                $out[] = [$s, $d, $c];
            }
        }

        return $out;
    }
}
