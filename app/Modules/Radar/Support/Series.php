<?php

namespace App\Modules\Radar\Support;

use Carbon\CarbonImmutable;

/** Đổi chuỗi điểm trong payload (nhiều kiểu khác nhau tuỳ nguồn) thành [{date, value}] để vẽ biểu đồ. */
class Series
{
    /** @return array<int, array{date: string, value: float}> */
    public static function fromPayload(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }
        $out = [];
        foreach ($raw as $p) {
            if (is_array($p) && array_is_list($p) && count($p) >= 2) {
                [$t, $v] = $p;
            } elseif (is_array($p)) {
                $t = $p['date'] ?? $p['time'] ?? $p['timestamp'] ?? null;
                $v = $p['value'] ?? $p['count'] ?? null;
            } else {
                continue;
            }
            if ($t === null || ! is_numeric($v)) {
                continue;
            }
            $date = is_numeric($t)
                ? CarbonImmutable::createFromTimestamp((int) ((float) $t > 1e11 ? $t / 1000 : $t))
                : CarbonImmutable::parse((string) $t);
            $out[] = ['date' => $date->toDateString(), 'value' => (float) $v];
        }
        usort($out, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return $out;
    }
}
