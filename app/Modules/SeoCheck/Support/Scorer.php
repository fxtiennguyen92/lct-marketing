<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Điểm sẵn sàng kỹ thuật 0–100: trung bình có trọng số (đạt = 1, nên sửa = 0,5, lỗi = 0).
 * Chỉ tiêu chí có trọng số trong config('seocheck.weights') mới tính điểm; "info" không tính.
 * Website bị loại khỏi Google hoặc Bing (noindex, nosnippet, robots.txt chặn hoặc lỗi, không tải được trang)
 * bị giới hạn tối đa config('seocheck.thresholds.knockout_cap') điểm.
 */
class Scorer
{
    /** @param  list<array<string, mixed>>  $checks */
    public static function score(array $checks): ?int
    {
        return self::result($checks)['score'];
    }

    /**
     * @param  list<array<string, mixed>>  $checks
     * @return array{score: ?int, raw: ?int, capped: bool}
     */
    public static function result(array $checks): array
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
            $weight = (float) ($weights[$check['id']] ?? 0);
            if ($value === null || $weight <= 0) {
                continue;
            }
            $total += $weight;
            $earned += $weight * $value;
        }

        $raw = $total > 0 ? (int) round($earned / $total * 100) : null;
        $capped = $raw !== null && EngineVerdict::shouldCap(EngineVerdict::evaluate($checks));
        $cap = (int) config('seocheck.thresholds.knockout_cap');

        return ['score' => $capped ? min($raw, $cap) : $raw, 'raw' => $raw, 'capped' => $capped && $raw > $cap];
    }
}
