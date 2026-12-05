<?php

namespace App\Modules\Progress\Support;

/**
 * Tìm dòng tiêu đề cột của một sheet.
 *
 * - Tìm ô có chữ "STT", ưu tiên trong vùng A1:C5; không thấy thì tìm rộng hơn (20 dòng × 6 cột đầu).
 * - Lấy cả dòng đó làm tiêu đề, tính từ cột STT sang phải.
 * - Tiêu đề 2 tầng: nếu dòng ngay dưới có Start/Deadline/KPIs (và ô STT trống, thường do gộp ô),
 *   ghép tầng trên (vd "Dự kiến", "Thực tế", ô gộp ngang) với tầng dưới → "Dự kiến Start", "Thực tế Start".
 */
class HeaderDetector
{
    private const SUB_KEYWORDS = ['start', 'deadline', 'kpi', 'bat dau', 'ket thuc', 'hoan thanh'];

    /**
     * @param  array<int, array<int, array{v: mixed, f: string}>>  $rows
     * @return array{row: int, col: int, data_start: int, two_rows: bool, outside: bool, labels: array<int, string>, signature: string}|null
     *                                                                                                                                       row/col/data_start: chỉ số 0-based
     */
    public static function detect(array $rows): ?array
    {
        $found = self::find($rows, 5, 3);
        $outside = false;
        if (! $found) {
            $found = self::find($rows, 20, 6);
            $outside = (bool) $found;
        }
        if (! $found) {
            return null;
        }
        [$r, $c] = $found;

        $top = self::labelsFrom($rows[$r] ?? [], $c);
        $next = $rows[$r + 1] ?? [];
        $sub = self::labelsFrom($next, $c);
        $twoRows = Cells::text(Cells::cell($next, $c)) === null
            && collect($sub)->contains(fn ($l) => self::hasAny(Cells::norm($l), self::SUB_KEYWORDS));

        $width = max(count($top), $twoRows ? count($sub) : 0);
        $labels = [];
        $carry = '';
        for ($i = 0; $i < $width; $i++) {
            $t = $top[$i] ?? '';
            $s = $twoRows ? ($sub[$i] ?? '') : '';
            if ($t !== '') {
                $carry = $t;
            }
            $labels[] = $s !== '' ? trim(($t !== '' ? $t : $carry).' '.$s) : $t;
        }
        // Bỏ cột trống ở cuối
        while ($labels && end($labels) === '') {
            array_pop($labels);
        }

        return [
            'row' => $r,
            'col' => $c,
            'data_start' => $r + ($twoRows ? 2 : 1),
            'two_rows' => $twoRows,
            'outside' => $outside,
            'labels' => $labels,
            'signature' => self::signature($labels),
        ];
    }

    /** Các sheet có cùng chữ ký thì dùng chung một cách ánh xạ cột. */
    public static function signature(array $labels): string
    {
        return sha1(json_encode(array_map(fn ($l) => Cells::norm($l), $labels)));
    }

    public static function isSttCell(?array $cell): bool
    {
        return Cells::norm(Cells::text($cell)) === 'stt';
    }

    public static function looksLikeSubHeader(array $row, int $col): bool
    {
        $hits = 0;
        foreach (self::labelsFrom($row, $col) as $l) {
            if (self::hasAny(Cells::norm($l), self::SUB_KEYWORDS)) {
                $hits++;
            }
        }

        return $hits >= 2;
    }

    private static function find(array $rows, int $maxRows, int $maxCols): ?array
    {
        for ($r = 0; $r < min($maxRows, count($rows)); $r++) {
            for ($c = 0; $c < $maxCols; $c++) {
                if (self::isSttCell(Cells::cell($rows[$r], $c))) {
                    return [$r, $c];
                }
            }
        }

        return null;
    }

    /** @return array<int, string> */
    private static function labelsFrom(array $row, int $col): array
    {
        $out = [];
        for ($i = $col; $i < count($row); $i++) {
            $out[] = Cells::text(Cells::cell($row, $i)) ?? '';
        }

        return $out;
    }

    private static function hasAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $n) {
            if (preg_match('/\b'.preg_quote($n, '/').'/', $haystack)) {
                return true;
            }
        }

        return false;
    }
}
