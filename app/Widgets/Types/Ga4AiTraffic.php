<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Models\DataSource;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\BaseWidget;
use App\Widgets\Detail\DetailTables;

/**
 * Traffic từ trợ lý AI (ChatGPT, Gemini, Claude, Perplexity…), xem định nghĩa ở config integrations.ga4.ai.
 * Số liệu lấy từ các chiều aiSessionSource / aiLandingPage do Ga4Syncer lưu riêng.
 */
class Ga4AiTraffic extends BaseWidget
{
    private const SOURCE_DIM = 'aiSessionSource';

    private const PAGE_DIM = 'aiLandingPage';

    private const ORGANIC = 'Organic Search';

    /** Tên hiển thị cho các nguồn hay gặp; nguồn khác giữ nguyên domain. */
    private const SOURCE_NAMES = [
        'chatgpt' => 'ChatGPT', 'openai' => 'ChatGPT', 'gemini' => 'Gemini', 'bard' => 'Gemini',
        'claude' => 'Claude', 'perplexity' => 'Perplexity', 'copilot' => 'Copilot', 'deepseek' => 'DeepSeek',
        'grok' => 'Grok', 'meta.ai' => 'Meta AI', 'mistral' => 'Mistral', 'notebooklm' => 'NotebookLM',
    ];

    private const NOTE = 'Gồm ChatGPT, Gemini, Claude, Perplexity… Click từ AI Overviews / AI Mode của Google vẫn nằm trong Organic Search.';

    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Ga4);
        if (! $this->metrics->has($src, 'sessions', $range, self::SOURCE_DIM)) {
            return $this->empty('Chưa có dữ liệu traffic từ AI trong khoảng thời gian này.');
        }

        $prev = $range->previous();
        $ai = fn (?DateRange $r) => $r ? $this->totals($src, $r) : null;
        $cur = $ai($range);
        $old = $ai($prev);
        $siteSessions = fn (?DateRange $r) => $r ? $this->metrics->sum($src, 'sessions', $r) : null;
        $share = fn ($t, $r) => $t ? M::safeDiv($t['sessions'], $siteSessions($r) ?? 0) : null;
        $organic = $this->channel($src, self::ORGANIC, $range);

        $series = [
            ['name' => 'Phiên từ AI', 'data' => array_values($this->metrics->series($src, 'sessions', $range, self::SOURCE_DIM)), 'type' => 'line', 'axis' => 0],
        ];
        if ($prev) {
            $series[] = ['name' => 'Phiên từ AI (kỳ trước)', 'data' => $this->alignCompare($this->metrics->series($src, 'sessions', $prev, self::SOURCE_DIM), $range->days()), 'type' => 'line', 'axis' => 0, 'compare' => true];
        }

        $sources = $this->sources($src, $range);

        return [
            'kind' => 'composite',
            'parts' => [
                ['kind' => 'kpis', 'items' => [
                    ['label' => 'Phiên từ AI', 'value' => $cur['sessions'], 'format' => 'number', 'delta' => M::delta($cur['sessions'], $old['sessions'] ?? null), 'delta_unit' => '%',
                        'spark' => array_values($this->metrics->series($src, 'sessions', $range, self::SOURCE_DIM))],
                    ['label' => 'Tỷ trọng trên tổng phiên', 'value' => $share($cur, $range), 'format' => 'percent', 'delta' => M::delta($share($cur, $range), $share($old, $prev)), 'delta_unit' => '%'],
                    ['label' => 'Tỷ lệ chuyển đổi', 'value' => $cur['conversion_rate'], 'format' => 'percent', 'delta' => M::delta($cur['conversion_rate'], $old['conversion_rate'] ?? null), 'delta_unit' => '%'],
                    ['label' => 'Tỷ lệ CĐ của Organic Search', 'value' => $organic['conversion_rate'], 'format' => 'percent'],
                ]],
                [
                    'kind' => 'line',
                    'x' => $range->dates(),
                    'series' => $series,
                    'axes' => [['format' => 'number']],
                    'annotations' => $this->annotations($company, $range),
                ],
                $this->topBars($sources, 'source', ['sessions' => 'Phiên'], top: $this->limit($settings, 6)),
            ],
            'note' => self::NOTE,
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Ga4);

        $daily = $this->daily($src, [
            'sessions' => ['sessions', self::SOURCE_DIM, null],
            'engaged' => ['engagedSessions', self::SOURCE_DIM, null],
            'conversions' => ['keyEvents', self::SOURCE_DIM, null],
            'site_sessions' => 'sessions',
        ], $range);
        $byDate = DetailTables::byDate('Traffic từ AI theo thời gian', [
            ['key' => 'sessions', 'label' => 'Phiên từ AI', 'format' => 'number'],
            ['key' => 'share', 'label' => 'Tỷ trọng trên tổng phiên', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'sessions', 'den' => 'site_sessions'],
            ['key' => 'engaged', 'label' => 'Phiên có tương tác', 'format' => 'number', 'hidden' => true],
            ['key' => 'engagement_rate', 'label' => 'Tỷ lệ tương tác', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'engaged', 'den' => 'sessions'],
            ['key' => 'conversions', 'label' => 'Chuyển đổi', 'format' => 'number'],
            ['key' => 'conversion_rate', 'label' => 'Tỷ lệ chuyển đổi', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'conversions', 'den' => 'sessions'],
            ['key' => 'site_sessions', 'label' => 'Tổng phiên toàn site', 'format' => 'number', 'hidden' => true],
        ], $daily, $range->group);

        $perf = [
            ['key' => 'name', 'label' => '', 'format' => 'text'],
            ['key' => 'sessions', 'label' => 'Phiên', 'format' => 'number', 'align' => 'right'],
            ['key' => 'engagement_rate', 'label' => 'Tỷ lệ tương tác', 'format' => 'percent', 'align' => 'right'],
            ['key' => 'conversions', 'label' => 'Chuyển đổi', 'format' => 'number', 'align' => 'right'],
            ['key' => 'conversion_rate', 'label' => 'Tỷ lệ chuyển đổi', 'format' => 'percent', 'align' => 'right'],
        ];
        $label = fn (string $l) => [['key' => 'name', 'label' => $l, 'format' => 'text'], ...array_slice($perf, 1)];
        $named = fn (array $rows, string $key) => array_map(fn ($r) => ['name' => $r[$key]] + $r, $rows);

        $ai = $this->totals($src, $range);
        $organic = $this->channel($src, self::ORGANIC, $range);
        $site = [
            'sessions' => $s = $this->metrics->sum($src, 'sessions', $range),
            'engagement_rate' => M::safeDiv($this->metrics->sum($src, 'engagedSessions', $range), $s),
            'conversions' => $c = $this->metrics->sum($src, 'keyEvents', $range),
            'conversion_rate' => M::safeDiv($c, $s),
        ];

        return [
            $byDate,
            ['title' => 'Theo nền tảng AI', 'columns' => $label('Nền tảng'), 'rows' => $named($this->sources($src, $range), 'source')],
            ['title' => 'Trang đích được AI dẫn tới', 'columns' => [['key' => 'name', 'label' => 'Trang đích', 'format' => 'text'], ...array_slice($perf, 1)], 'rows' => $named($this->rows($src, self::PAGE_DIM, $range, fn ($p) => $p === '' ? '(không xác định)' : $p), 'source')],
            ['title' => 'So sánh chất lượng', 'columns' => $label('Nhóm'), 'rows' => [
                ['name' => 'Từ AI'] + $ai,
                ['name' => self::ORGANIC] + $organic,
                ['name' => 'Toàn site'] + $site,
            ]],
        ];
    }

    /** @return array{sessions: float, engagement_rate: ?float, conversions: float, conversion_rate: ?float} */
    private function totals(DataSource $src, DateRange $range): array
    {
        $s = $this->metrics->sum($src, 'sessions', $range, self::SOURCE_DIM);
        $e = $this->metrics->sum($src, 'engagedSessions', $range, self::SOURCE_DIM);
        $c = $this->metrics->sum($src, 'keyEvents', $range, self::SOURCE_DIM);

        return ['sessions' => $s, 'engagement_rate' => M::safeDiv($e, $s), 'conversions' => $c, 'conversion_rate' => M::safeDiv($c, $s)];
    }

    private function channel(?DataSource $src, string $channel, DateRange $range): array
    {
        $m = $this->metrics->breakdown($src, 'sessionDefaultChannelGroup', ['sessions', 'engagedSessions', 'keyEvents'], $range)[$channel] ?? [];
        $s = $m['sessions'] ?? 0;
        $c = $m['keyEvents'] ?? 0;

        return ['sessions' => $s, 'engagement_rate' => M::safeDiv($m['engagedSessions'] ?? 0, $s), 'conversions' => $c, 'conversion_rate' => M::safeDiv($c, $s)];
    }

    /** Nguồn AI đã gộp theo tên nền tảng (chatgpt.com + chat.openai.com → ChatGPT). */
    private function sources(DataSource $src, DateRange $range): array
    {
        return $this->rows($src, self::SOURCE_DIM, $range, fn ($s) => $this->sourceName($s));
    }

    /** Gộp breakdown theo nhãn, tính tỷ lệ, sắp giảm dần theo phiên. */
    private function rows(DataSource $src, string $dim, DateRange $range, callable $label): array
    {
        $grouped = [];
        foreach ($this->metrics->breakdown($src, $dim, ['sessions', 'engagedSessions', 'keyEvents'], $range) as $value => $m) {
            $key = $label((string) $value);
            foreach (['sessions', 'engagedSessions', 'keyEvents'] as $metric) {
                $grouped[$key][$metric] = ($grouped[$key][$metric] ?? 0) + ($m[$metric] ?? 0);
            }
        }

        $out = [];
        foreach ($grouped as $key => $m) {
            $out[] = [
                'source' => $key,
                'sessions' => $m['sessions'],
                'engagement_rate' => M::safeDiv($m['engagedSessions'], $m['sessions']),
                'conversions' => $m['keyEvents'],
                'conversion_rate' => M::safeDiv($m['keyEvents'], $m['sessions']),
            ];
        }
        usort($out, fn ($a, $b) => $b['sessions'] <=> $a['sessions']);

        return $out;
    }

    private function sourceName(string $source): string
    {
        $s = strtolower($source);
        foreach (self::SOURCE_NAMES as $needle => $name) {
            if (str_contains($s, $needle)) {
                return $name;
            }
        }

        return $source === '' ? '(không xác định)' : $source;
    }
}
