<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Gom dữ liệu biểu đồ theo ngày thành theo tuần hoặc theo tháng.
 * Áp dụng cho mọi khối "line" (kể cả bên trong "composite"), để widget không phải tự xử lý.
 * Mặc định cộng dồn; series có 'agg' => 'avg' thì lấy trung bình, 'last' thì lấy giá trị cuối,
 * 'ratio' => ['num' => [...], 'den' => [...]] thì tính lại tỷ lệ từ tổng các series khác trong nhóm.
 */
class Bucketizer
{
    public static function apply(array $payload, string $group): array
    {
        if (($payload['kind'] ?? null) === 'composite') {
            $payload['parts'] = array_map(fn ($p) => self::apply($p, $group), $payload['parts']);

            return $payload;
        }
        if (($payload['kind'] ?? null) !== 'line' || empty($payload['x'])) {
            return $payload;
        }

        $payload['granularity'] = $group;
        if ($group === 'day') {
            return $payload;
        }

        // Ánh xạ từng vị trí ngày → khoá nhóm (thứ Hai đầu tuần, hoặc ngày 1 của tháng)
        $keys = array_map(fn ($d) => self::key($d, $group), $payload['x']);
        $buckets = array_values(array_unique($keys));
        $indexOf = array_flip($buckets);

        foreach ($payload['series'] as &$series) {
            $groups = array_fill(0, count($buckets), []);
            foreach ($series['data'] as $i => $v) {
                if (isset($keys[$i]) && $v !== null) {
                    $groups[$indexOf[$keys[$i]]][] = $v;
                }
            }
            $series['data'] = array_map(function ($vals) use ($series) {
                if (! $vals) {
                    return null;
                }

                return match ($series['agg'] ?? 'sum') {
                    'avg' => round(array_sum($vals) / count($vals), 4),
                    'last' => end($vals),
                    default => array_sum($vals),
                };
            }, $groups);
        }
        unset($series);

        // Series tỷ lệ ('ratio' => ['num' => [chỉ số series], 'den' => [...]]) tính lại từ tổng của nhóm, không cộng tỷ lệ từng ngày
        foreach ($payload['series'] as &$series) {
            if (! isset($series['ratio'])) {
                continue;
            }
            $all = $payload['series'];
            $series['data'] = array_map(function ($i) use ($all, $series) {
                $sum = fn (array $idx) => array_sum(array_map(fn ($k) => (float) ($all[$k]['data'][$i] ?? 0), $idx));
                $den = $sum($series['ratio']['den']);

                return $den > 0 ? round($sum($series['ratio']['num']) / $den, 4) : null;
            }, array_keys($buckets));
        }
        unset($series);

        if (! empty($payload['annotations'])) {
            foreach ($payload['annotations'] as &$a) {
                $a['date'] = self::key($a['date'], $group);
            }
            unset($a);
        }

        $payload['x'] = $buckets;

        // Nhóm đầu tiên thiếu ngày (khoảng bắt đầu giữa tuần/tháng) làm biểu đồ tụt giả ở đầu → bỏ khỏi biểu đồ.
        // Số tổng ở KPI và phần tóm tắt không bị ảnh hưởng vì được tính riêng.
        $firstDays = count(array_filter($keys, fn ($k) => $k === $buckets[0]));
        $fullDays = $group === 'week' ? 7 : CarbonImmutable::parse($buckets[0])->daysInMonth;
        if (count($buckets) > 2 && $firstDays < $fullDays) {
            $payload['x'] = array_slice($payload['x'], 1);
            foreach ($payload['series'] as &$series) {
                $series['data'] = array_slice($series['data'], 1);
            }
            unset($series);
        }

        return $payload;
    }

    private static function key(string $date, string $group): string
    {
        $d = CarbonImmutable::parse($date);

        return ($group === 'week' ? $d->startOfWeek(CarbonImmutable::MONDAY) : $d->startOfMonth())->format('Y-m-d');
    }
}
