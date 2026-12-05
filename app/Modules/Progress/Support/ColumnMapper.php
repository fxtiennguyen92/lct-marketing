<?php

namespace App\Modules\Progress\Support;

/**
 * Tự đoán cột nào là trường nào, dựa trên tên cột (và kiểu dữ liệu để gợi ý).
 *
 * Ngày bắt đầu (Start) / Ngày hoàn thành (Deadline) / KPIs:
 *   - "Hoàn thành KPIs" là KPI thực tế
 *   - tên có "dự kiến / kế hoạch / plan" → dự kiến; "thực tế / actual" → thực tế
 *   - không ghi rõ và có 2 cột cùng loại → cột đầu là dự kiến, cột sau là thực tế
 *   - chỉ có 1 cột (mẫu cũ, thường là thực tế) → ĐỂ TRỐNG cho người dùng tự chọn, kèm ghi chú
 */
class ColumnMapper
{
    private const PATTERNS = [
        'stt' => ['^stt$'],
        'channel' => ['\bkenh\b', '\bchannel\b', 'nen tang'],
        // Trước "Công việc" để "Nhóm công việc" không bị nhận nhầm là cột Công việc
        'work_group' => ['nhom viec', 'nhom cong viec', 'loai viec', 'loai cong viec'],
        'business' => ['nghiep vu'],
        'task' => ['cong viec', 'hang muc', 'noi dung', 'dau viec', '\btask\b'],
        'priority' => ['uu tien', 'priority'],
    ];

    // KPI xét trước: "Hoàn thành KPIs" là cột KPI thực tế, không phải cột ngày hoàn thành
    private const KINDS = [
        'kpi' => ['\bkpi'],
        'start' => ['\bstart\b', 'bat dau'],
        'end' => ['deadline', 'ket thuc', 'hoan thanh', '\bend\b', '\bhan\b'],
    ];

    private const PLAN_WORDS = ['du kien', 'ke hoach', '\bplan'];

    private const ACTUAL_WORDS = ['thuc te', 'actual'];

    /**
     * @param  array<int, string>  $labels  tiêu đề, vị trí 0 = cột STT
     * @return array{mapping: array<string, int|null>, notes: array<int, string>}
     */
    public static function auto(array $labels): array
    {
        $mapping = array_fill_keys(array_keys(Fields::ALL), null);
        $notes = [];
        $norm = array_map(fn ($l) => Cells::norm($l), $labels);
        $used = [];

        foreach (self::PATTERNS as $field => $patterns) {
            foreach ($norm as $i => $n) {
                if (! isset($used[$i]) && self::match($n, $patterns)) {
                    $mapping[$field] = $i;
                    $used[$i] = true;
                    break;
                }
            }
        }

        // Cột % KPIs / tỉ lệ: không đọc (tự tính), chỉ đánh dấu để không bị nhầm là cột KPIs
        foreach ($norm as $i => $n) {
            if (! isset($used[$i]) && (str_contains($n, '%') || self::match($n, ['ty le', 'phan tram']))) {
                $used[$i] = true;
            }
        }

        foreach (self::KINDS as $kind => $patterns) {
            $cols = [];
            foreach ($norm as $i => $n) {
                if (! isset($used[$i]) && self::match($n, $patterns)) {
                    $cols[] = $i;
                }
            }
            $plan = $actual = null;
            $unlabeled = [];
            foreach ($cols as $i) {
                $used[$i] = true;
                if (self::match($norm[$i], self::PLAN_WORDS)) {
                    $plan ??= $i;
                } elseif (self::match($norm[$i], self::ACTUAL_WORDS) || ($kind === 'kpi' && self::match($norm[$i], ['hoan thanh']))) {
                    $actual ??= $i;
                } else {
                    $unlabeled[] = $i;
                }
            }
            if (count($unlabeled) >= 2 && $plan === null && $actual === null) {
                [$plan, $actual] = [$unlabeled[0], $unlabeled[1]];
            } elseif ($unlabeled) {
                // Đã biết một bên thì cột còn lại là bên kia
                if ($plan !== null && $actual === null) {
                    $actual = $unlabeled[0];
                } elseif ($actual !== null && $plan === null) {
                    $plan = $unlabeled[0];
                } elseif (count($unlabeled) === 1) {
                    $notes[] = 'Chỉ có 1 cột "'.$labels[$unlabeled[0]].'" (mẫu cũ?). Chọn tay cột này là dự kiến hay thực tế.';
                }
            }
            $mapping["plan_{$kind}"] = $plan;
            $mapping["actual_{$kind}"] = $actual;
        }

        foreach (Fields::ALL as $field => $def) {
            if ($mapping[$field] === null && ! in_array($field, ['plan_start', 'plan_end', 'plan_kpi', 'actual_start', 'actual_end', 'actual_kpi'], true)) {
                $notes[] = 'Chưa tìm thấy cột "'.$def['label'].'".';
            }
        }

        return ['mapping' => $mapping, 'notes' => $notes];
    }

    /**
     * Kiểu dữ liệu thật của từng cột (dựa trên các dòng dữ liệu đầu tiên), để gợi ý khi chọn cột.
     *
     * @return array<int, array{filled: int, date: int, number: int, percent: int, hint: string}>
     */
    public static function profile(array $rows, int $dataStart, int $col, int $width, int $sample = 200): array
    {
        $stats = [];
        for ($i = 0; $i < $width; $i++) {
            $stats[$i] = ['filled' => 0, 'date' => 0, 'number' => 0, 'percent' => 0];
        }
        $seen = 0;
        for ($r = $dataStart; $r < count($rows) && $seen < $sample; $r++) {
            $row = $rows[$r];
            // Chỉ lấy dòng dữ liệu thật (STT là số), bỏ dòng nhóm và tiêu đề lặp lại
            if (! preg_match('/^\d+([.,]\d+)?\.?$/', (string) Cells::text(Cells::cell($row, $col)))) {
                continue;
            }
            $seen++;
            for ($i = 0; $i < $width; $i++) {
                $cell = Cells::cell($row, $col + $i);
                if (! $cell) {
                    continue;
                }
                $stats[$i]['filled']++;
                if (Cells::date($cell) !== null) {
                    $stats[$i]['date']++;
                } elseif (str_ends_with(trim((string) $cell['f']), '%')) {
                    $stats[$i]['percent']++;
                } elseif (Cells::number($cell) !== null && preg_match('/^[\d.,\s%-]+$/', (string) ($cell['f'] ?: $cell['v']))) {
                    $stats[$i]['number']++;
                }
            }
        }
        foreach ($stats as $i => $s) {
            $f = max(1, $s['filled']);
            $stats[$i]['hint'] = match (true) {
                $s['filled'] === 0 => 'trống',
                $s['date'] / $f >= 0.6 => 'ngày '.round($s['date'] / $f * 100).'%',
                $s['percent'] / $f >= 0.6 => 'phần trăm',
                $s['number'] / $f >= 0.6 => 'số '.round($s['number'] / $f * 100).'%',
                default => 'chữ',
            };
        }

        return $stats;
    }

    /** Cảnh báo khi kiểu dữ liệu của cột không khớp trường (vd chọn cột chữ cho Start). */
    public static function typeWarnings(array $mapping, array $profile, array $labels): array
    {
        $out = [];
        foreach ($mapping as $field => $offset) {
            if ($offset === null || ! isset($profile[$offset]) || $profile[$offset]['filled'] < 3) {
                continue;
            }
            $p = $profile[$offset];
            $type = Fields::ALL[$field]['type'];
            $ratio = $type === 'date' ? $p['date'] / $p['filled'] : ($type === 'number' ? ($p['number'] + $p['percent']) / $p['filled'] : 1);
            if (in_array($type, ['date', 'number'], true) && $ratio < 0.5) {
                $out[$field] = 'Cột "'.($labels[$offset] ?? '').'" phần lớn không phải '.($type === 'date' ? 'ngày' : 'số').' ('.$p['hint'].').';
            }
        }

        return $out;
    }

    private static function match(string $haystack, array $patterns): bool
    {
        foreach ($patterns as $p) {
            if (preg_match('/'.$p.'/', $haystack)) {
                return true;
            }
        }

        return false;
    }
}
