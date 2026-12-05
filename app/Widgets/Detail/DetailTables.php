<?php

namespace App\Widgets\Detail;

use Carbon\CarbonImmutable;

/**
 * Bảng dữ liệu cho trang chi tiết widget và file Excel.
 *
 * Một bảng: ['title', 'columns' => [cột], 'rows' => [dòng], 'granularity' => day|week|month]
 * Một cột:  ['key', 'label', 'format' => text|date|number|percent|decimal|money|position|signed|duration|url,
 *            'align' => left|right, 'hidden' => bool (ẩn mặc định, vẫn xuất Excel)]
 * Định dạng riêng từng ô (ví dụ cột "Giá trị" của bảng KPI): $row["{$key}__format"].
 */
class DetailTables
{
    /** Chuyển dữ liệu biểu đồ (theo "kind") thành bảng. */
    public static function fromPayload(array $payload, string $group = 'day'): array
    {
        return match ($payload['kind'] ?? null) {
            'composite' => array_merge(...array_map(fn ($p) => self::fromPayload($p, $group), $payload['parts'])),
            'line' => [self::fromLine($payload, $group)],
            'bar' => [self::fromBar($payload)],
            'table' => [self::fromTable($payload)],
            'kpis' => [self::fromKpis($payload)],
            'posts' => [self::fromPosts($payload)],
            'heatmap' => [self::fromHeatmap($payload)],
            'list' => [self::fromList($payload)],
            default => [],
        };
    }

    private static function fromLine(array $p, string $group): array
    {
        $axes = $p['axes'] ?? [['format' => 'number']];
        $columns = [self::dateColumn($p['granularity'] ?? $group)];
        foreach ($p['series'] as $i => $s) {
            $columns[] = [
                'key' => "s{$i}",
                'label' => $s['name'],
                'format' => $axes[min($s['axis'] ?? 0, count($axes) - 1)]['format'] ?? 'number',
                'align' => 'right',
            ];
        }
        $rows = [];
        foreach ($p['x'] as $j => $date) {
            $row = ['date' => $date];
            foreach ($p['series'] as $i => $s) {
                $v = $s['data'][$j] ?? null;
                // "Bỏ theo dõi" được vẽ âm cho dễ nhìn; trong bảng hiện số dương
                $row["s{$i}"] = $v !== null && ($s['tone'] ?? null) === 'danger' ? abs($v) : $v;
            }
            $rows[] = $row;
        }

        return ['title' => 'Theo thời gian', 'columns' => $columns, 'rows' => $rows, 'granularity' => $p['granularity'] ?? $group];
    }

    private static function fromBar(array $p): array
    {
        $columns = [['key' => 'category', 'label' => 'Nhóm', 'format' => 'text']];
        foreach ($p['series'] as $i => $s) {
            $columns[] = ['key' => "s{$i}", 'label' => $s['name'], 'format' => $s['format'] ?? $p['format'] ?? 'number', 'align' => 'right'];
        }
        $rows = [];
        foreach ($p['categories'] as $j => $cat) {
            $row = ['category' => $cat];
            foreach ($p['series'] as $i => $s) {
                $row["s{$i}"] = $s['data'][$j] ?? null;
            }
            $rows[] = $row;
        }

        return ['title' => 'Theo nhóm', 'columns' => $columns, 'rows' => $rows];
    }

    private static function fromTable(array $p): array
    {
        $columns = array_map(fn ($c) => [
            'key' => $c['key'],
            'label' => $c['label'],
            'format' => in_array($c['format'] ?? null, [null, 'path'], true) ? 'text' : $c['format'],
            'align' => $c['align'] ?? 'left',
        ], $p['columns']);

        return ['title' => 'Dữ liệu', 'columns' => $columns, 'rows' => $p['rows']];
    }

    private static function fromKpis(array $p): array
    {
        $rows = array_map(fn ($it) => [
            'label' => $it['label'],
            'source' => strtoupper(['facebook' => 'fb', 'instagram' => 'ig', 'google_ads' => 'ads'][$it['source'] ?? ''] ?? ($it['source'] ?? '')),
            'value' => $it['value'],
            'value__format' => $it['format'],
            'previous' => $it['previous'] ?? null,
            'previous__format' => $it['format'],
            'delta' => $it['delta'],
            'delta_unit' => ($it['delta_unit'] ?? '%') === 'pt' ? 'điểm %' : '%',
        ], $p['items']);

        return ['title' => 'Chỉ số', 'columns' => [
            ['key' => 'label', 'label' => 'Chỉ số', 'format' => 'text'],
            ['key' => 'source', 'label' => 'Nguồn', 'format' => 'text'],
            ['key' => 'value', 'label' => 'Kỳ này', 'format' => 'number', 'align' => 'right'],
            ['key' => 'previous', 'label' => 'Kỳ so sánh', 'format' => 'number', 'align' => 'right'],
            ['key' => 'delta', 'label' => 'Thay đổi', 'format' => 'signed_decimal', 'align' => 'right'],
            ['key' => 'delta_unit', 'label' => 'Đơn vị', 'format' => 'text', 'hidden' => true],
        ], 'rows' => $rows];
    }

    private static function fromPosts(array $p): array
    {
        $rows = array_map(fn ($it) => [
            'published_at' => $it['published_at'],
            'message' => $it['message'],
            'type' => $it['type'] ?? null,
            'views' => $it['views'] ?? null,
            'reach' => $it['reach'] ?? null,
            'reactions' => $it['reactions'] ?? null,
            'comments' => $it['comments'] ?? null,
            'shares' => $it['shares'] ?? null,
            'clicks' => $it['clicks'] ?? null,
            'interactions' => $it['interactions'] ?? null,
            'rate' => $it['rate'] ?? null,
            'permalink' => $it['permalink'] ?? null,
        ], $p['items']);

        return ['title' => 'Bài đăng', 'columns' => [
            ['key' => 'published_at', 'label' => 'Ngày đăng', 'format' => 'datetime'],
            ['key' => 'message', 'label' => 'Nội dung', 'format' => 'text', 'wide' => true],
            ['key' => 'type', 'label' => 'Loại', 'format' => 'text', 'hidden' => true],
            ['key' => 'views', 'label' => 'Lượt xem', 'format' => 'number', 'align' => 'right'],
            ['key' => 'reach', 'label' => 'Người xem', 'format' => 'number', 'align' => 'right', 'hidden' => true],
            ['key' => 'reactions', 'label' => 'Cảm xúc', 'format' => 'number', 'align' => 'right'],
            ['key' => 'comments', 'label' => 'Bình luận', 'format' => 'number', 'align' => 'right'],
            ['key' => 'shares', 'label' => 'Chia sẻ', 'format' => 'number', 'align' => 'right'],
            ['key' => 'clicks', 'label' => 'Lượt click', 'format' => 'number', 'align' => 'right', 'hidden' => true],
            ['key' => 'interactions', 'label' => 'Tổng tương tác', 'format' => 'number', 'align' => 'right'],
            ['key' => 'rate', 'label' => 'Tỷ lệ tương tác', 'format' => 'percent', 'align' => 'right'],
            ['key' => 'permalink', 'label' => 'Liên kết', 'format' => 'url'],
        ], 'rows' => $rows];
    }

    private static function fromHeatmap(array $p): array
    {
        $rows = array_map(fn ($d) => [
            'day' => $p['y'][$d[1]] ?? '',
            'day_order' => $d[1],
            'slot_order' => $d[0],
            'slot' => $p['x'][$d[0]] ?? '',
            'value' => $d[2],
            'count' => $d[3] ?? null,
        ], $p['data']);
        usort($rows, fn ($a, $b) => [$a['day_order'], $a['slot_order']] <=> [$b['day_order'], $b['slot_order']]);

        return ['title' => $p['table_title'] ?? 'Theo ngày và giờ đăng', 'columns' => array_merge([
            ['key' => 'day', 'label' => 'Ngày trong tuần', 'format' => 'text'],
            ['key' => 'slot', 'label' => 'Khung giờ', 'format' => 'text'],
            ['key' => 'value', 'label' => $p['value_label'] ?? 'Tỷ lệ tương tác TB', 'format' => $p['format'] ?? 'percent', 'align' => 'right'],
            ['key' => 'count', 'label' => $p['count_label'] ?? 'Số bài', 'format' => 'number', 'align' => 'right'],
        ]), 'rows' => array_map(fn ($r) => array_diff_key($r, ['day_order' => 1, 'slot_order' => 1]), $rows)];
    }

    private static function fromList(array $p): array
    {
        return ['title' => 'Biến động', 'columns' => [
            ['key' => 'title', 'label' => 'Chỉ số', 'format' => 'text'],
            ['key' => 'source', 'label' => 'Nguồn', 'format' => 'text'],
            ['key' => 'delta', 'label' => 'Thay đổi (%)', 'format' => 'signed_decimal', 'align' => 'right'],
            ['key' => 'detail', 'label' => 'Chi tiết', 'format' => 'text', 'wide' => true],
        ], 'rows' => array_map(fn ($it) => [
            'title' => $it['title'],
            'source' => strtoupper($it['source'] ?? ''),
            'delta' => $it['delta'],
            'detail' => $it['detail'],
        ], $p['items'])];
    }

    public static function dateColumn(string $group): array
    {
        return ['key' => 'date', 'label' => ['day' => 'Ngày', 'week' => 'Tuần (từ thứ Hai)', 'month' => 'Tháng'][$group] ?? 'Ngày', 'format' => 'date'];
    }

    /**
     * Bảng theo thời gian dựng từ dữ liệu ngày, gom theo tuần/tháng đúng cách:
     *  - 'sum' (mặc định) cộng dồn, 'last' lấy giá trị cuối, 'avg' trung bình
     *  - 'ratio' = tổng cột num ÷ tổng cột den (tỷ lệ tương tác, CTR… không được cộng)
     *  - 'wavg'  = trung bình có trọng số theo cột weight (vị trí trung bình theo lượt hiển thị)
     *
     * @param  array<string, array<string, float|null>>  $daily  [Y-m-d => [key => value]]
     */
    public static function byDate(string $title, array $columns, array $daily, string $group): array
    {
        ksort($daily);
        $buckets = [];
        foreach ($daily as $date => $values) {
            $d = CarbonImmutable::parse($date);
            $key = match ($group) {
                'week' => $d->startOfWeek(CarbonImmutable::MONDAY)->format('Y-m-d'),
                'month' => $d->startOfMonth()->format('Y-m-d'),
                default => $date,
            };
            $buckets[$key][] = $values;
        }

        $rows = [];
        foreach ($buckets as $date => $days) {
            $row = ['date' => $date];
            $sum = fn ($k) => array_sum(array_map(fn ($v) => (float) ($v[$k] ?? 0), $days));
            $has = fn ($k) => count(array_filter($days, fn ($v) => ($v[$k] ?? null) !== null)) > 0;
            foreach ($columns as $c) {
                $k = $c['key'];
                $row[$k] = match ($c['agg'] ?? 'sum') {
                    'ratio' => ($den = $sum($c['den'])) > 0 ? $sum($c['num']) / $den : null,
                    'wavg' => ($w = $sum($c['weight'])) > 0
                        ? array_sum(array_map(fn ($v) => (float) ($v[$k] ?? 0) * (float) ($v[$c['weight']] ?? 0), $days)) / $w
                        : null,
                    'last' => ($vals = array_values(array_filter(array_column($days, $k), fn ($v) => $v !== null))) ? end($vals) : null,
                    'avg' => ($vals = array_filter(array_column($days, $k), fn ($v) => $v !== null)) ? array_sum($vals) / count($vals) : null,
                    default => $has($k) ? $sum($k) : null,
                };
            }
            $rows[] = $row;
        }

        $columns = array_map(fn ($c) => array_diff_key($c, array_flip(['agg', 'num', 'den', 'weight'])) + ['align' => 'right'], $columns);

        return ['title' => $title, 'columns' => [self::dateColumn($group), ...$columns], 'rows' => $rows, 'granularity' => $group];
    }
}
