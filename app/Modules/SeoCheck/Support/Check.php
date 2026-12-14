<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Một tiêu chí kiểm tra. Lưu dạng mảng trong seo_checks.results để hiển thị lại không cần chạy lại.
 *
 * status: pass (đạt) · warn (nên sửa) · fail (lỗi nặng) · info (thông tin, không tính điểm)
 */
class Check
{
    public const PASS = 'pass';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    public const INFO = 'info';

    /**
     * @param  list<array{label: string, status: string, note?: string|null}>|null  $items  bảng chi tiết (vd từng bot)
     * @return array<string, mixed>
     */
    public static function make(string $id, string $status, string $title, string $detail, ?string $fix = null, ?string $code = null, ?array $items = null): array
    {
        return array_filter([
            'id' => $id,
            'status' => $status,
            'title' => $title,
            'detail' => $detail,
            'fix' => $fix,
            'code' => $code,
            'items' => $items,
        ], fn ($v) => $v !== null);
    }
}
