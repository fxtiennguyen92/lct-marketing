<?php

namespace App\Modules\Progress\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Đọc giá trị một ô Google Sheet. Mỗi ô có hai dạng:
 *   v: giá trị gốc (số, ngày dạng số serial, chữ)
 *   f: giá trị hiển thị ("05/12/2026", "80%", "1.000")
 * Dùng cả hai để đoán đúng kiểu: ngày nhập dạng chữ, phần trăm, số có dấu chấm nghìn…
 */
class Cells
{
    /** @return array{v: mixed, f: string}|null */
    public static function cell(array $row, int $index): ?array
    {
        $c = $row[$index] ?? null;
        if ($c === null || (trim((string) ($c['f'] ?? '')) === '' && ($c['v'] ?? '') === '')) {
            return null;
        }

        return $c;
    }

    public static function text(?array $cell): ?string
    {
        if (! $cell) {
            return null;
        }
        $t = trim(preg_replace('/\s+/u', ' ', (string) ($cell['f'] !== '' ? $cell['f'] : $cell['v'])));

        return $t === '' ? null : $t;
    }

    /** Chữ thường, bỏ dấu, gộp khoảng trắng: "Công  Việc" → "cong viec" */
    public static function norm(?string $text): string
    {
        $t = Str::lower(Str::ascii(str_replace(['đ', 'Đ'], 'd', (string) $text)));

        return trim(preg_replace('/[^a-z0-9%]+/', ' ', $t));
    }

    /** Ngày (Y-m-d) hoặc null. $year dùng khi ô chỉ ghi ngày/tháng. */
    public static function date(?array $cell, ?int $year = null): ?string
    {
        if (! $cell) {
            return null;
        }
        $v = $cell['v'] ?? null;
        $f = trim((string) ($cell['f'] ?? ''));

        // Ô kiểu ngày của Google Sheets: v là số serial (ngày kể từ 30/12/1899), f là chuỗi hiển thị
        if (is_numeric($v) && ! is_string($v) && $v > 20000 && $v < 80000 && ! preg_match('/^[\d.,\s]+$/', $f)) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) floor($v))->toDateString();
        }

        $s = $f !== '' ? $f : (string) $v;
        $s = trim(preg_replace('/^(thứ\s*\w+|t[2-7]|cn)[,\s]+/iu', '', $s)); // bỏ "Thứ 2, …"
        if (preg_match('/^(\d{4})[\/.\-](\d{1,2})[\/.\-](\d{1,2})/', $s, $m)) {
            return self::ymd((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{2,4})\b/', $s, $m)) {
            $y = (int) $m[3];

            return self::ymd($y < 100 ? 2000 + $y : $y, (int) $m[2], (int) $m[1]); // ngày trước tháng (kiểu Việt Nam)
        }
        if (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})$/', $s, $m)) {
            return self::ymd($year ?? (int) now()->year, (int) $m[2], (int) $m[1]);
        }

        return null;
    }

    /** Số hoặc null. Hiểu "1.000", "1.234,5", "10%", "5 bài". */
    public static function number(?array $cell): ?float
    {
        if (! $cell) {
            return null;
        }
        $v = $cell['v'] ?? null;
        if (is_int($v) || is_float($v)) {
            return str_ends_with(trim((string) ($cell['f'] ?? '')), '%') ? round($v * 100, 4) : (float) $v;
        }
        $s = str_replace(' ', '', (string) ($cell['f'] ?: $v));
        if (! preg_match('/-?[\d.,]+/', $s, $m)) {
            return null;
        }
        $n = $m[0];
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $n)) {        // 1.234.567,89
            $n = str_replace(['.', ','], ['', '.'], $n);
        } elseif (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $n)) {  // 1,234,567.89
            $n = str_replace(',', '', $n);
        } else {
            $n = str_replace(',', '.', $n);
        }

        return is_numeric($n) ? (float) $n : null;
    }

    /** Phần trăm (0–100+). Ô định dạng % hoặc chữ "80%"; số ≤ 1.5 không có dấu % được hiểu là tỉ lệ (0.8 → 80). */
    public static function percent(?array $cell): ?float
    {
        if (! $cell) {
            return null;
        }
        $f = trim((string) ($cell['f'] ?? ''));
        $v = $cell['v'] ?? null;
        if (str_ends_with($f, '%') || str_ends_with(trim((string) $v), '%')) {
            $n = self::number(['v' => null, 'f' => rtrim($f !== '' ? $f : (string) $v, '%')]);

            return $n;
        }
        $n = self::number($cell);
        if ($n === null) {
            return null;
        }

        return abs($n) <= 1.5 ? round($n * 100, 2) : $n;
    }

    public static function columnLetter(int $index): string
    {
        $s = '';
        $index++;
        while ($index > 0) {
            $m = ($index - 1) % 26;
            $s = chr(65 + $m).$s;
            $index = intdiv($index - $m, 26);
        }

        return $s;
    }

    private static function ymd(int $y, int $m, int $d): ?string
    {
        return checkdate($m, $d, $y) && $y >= 2000 && $y <= 2100 ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }
}
