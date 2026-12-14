<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Điểm 0–100: trung bình có trọng số (đạt = 1, nên sửa = 0,5, lỗi = 0). Tiêu chí "info" không tính.
 */
class Scorer
{
    /** @param  list<array<string, mixed>>  $checks */
    public static function score(array $checks): ?int
    {
        $weights = config('seocheck.weights', []);
        $total = 0.0;
        $earned = 0.0;

        foreach ($checks as $check) {
            $value = match ($check['status'] ?? null) {
                Check::PASS => 1.0,
                Check::WARN => 0.5,
                Check::FAIL => 0.0,
                default => null,
            };
            if ($value === null) {
                continue;
            }
            $weight = (float) ($weights[$check['id']] ?? 1);
            $total += $weight;
            $earned += $weight * $value;
        }

        return $total > 0 ? (int) round($earned / $total * 100) : null;
    }
}
