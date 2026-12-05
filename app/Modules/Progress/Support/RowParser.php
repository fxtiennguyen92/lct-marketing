<?php

namespace App\Modules\Progress\Support;

use Carbon\CarbonImmutable;

/**
 * Đọc từng dòng của một sheet theo cách ánh xạ cột, phân loại:
 *   data    dòng công việc
 *   group   dòng tiêu đề nhóm nằm giữa file (vd "THÁNG 12 - CHIẾN DỊCH NOEL")
 *   header  dòng tiêu đề cột lặp lại giữa file
 * Dòng trống bị bỏ qua.
 *
 * Một dòng là dữ liệu khi: STT là số, HOẶC có ít nhất một ô ngày đọc được,
 * HOẶC có Công việc kèm Kênh/Ưu tiên/KPI. Còn lại mà có chữ → dòng nhóm.
 * Ô Kênh / Nhóm việc / Nghiệp vụ để trống (thường do gộp ô dọc) được lấy theo dòng dữ liệu ngay trên trong cùng nhóm.
 */
class RowParser
{
    /**
     * @param  array<string, int|null>  $mapping  trường → vị trí cột tính từ cột STT
     * @return array<int, array{row: int, type: string, group: ?string, values: array, warnings: array<int, string>}>
     */
    public static function parse(array $rows, int $headerCol, int $dataStart, array $mapping, ?int $year = null): array
    {
        $out = [];
        $group = null;
        $last = [];
        $afterHeader = false;

        for ($r = $dataStart; $r < count($rows); $r++) {
            $row = $rows[$r];
            $get = fn (string $field) => ($mapping[$field] ?? null) !== null ? Cells::cell($row, $headerCol + $mapping[$field]) : null;
            $texts = array_values(array_filter(array_map(fn ($c) => Cells::text($c), $row)));
            if (! $texts) {
                continue;
            }

            // Tiêu đề cột lặp lại giữa file (và tầng dưới của nó nếu có)
            if (HeaderDetector::isSttCell(Cells::cell($row, $headerCol))) {
                $out[] = ['row' => $r + 1, 'type' => 'header', 'group' => $group, 'values' => [], 'warnings' => []];
                $afterHeader = true;

                continue;
            }
            if ($afterHeader && Cells::text(Cells::cell($row, $headerCol)) === null && HeaderDetector::looksLikeSubHeader($row, $headerCol)) {
                $out[] = ['row' => $r + 1, 'type' => 'header', 'group' => $group, 'values' => [], 'warnings' => []];
                $afterHeader = false;

                continue;
            }
            $afterHeader = false;

            $sttText = Cells::text($get('stt'));
            $sttIsNumber = $sttText !== null && preg_match('/^\d+([.,]\d+)?\.?$/', $sttText);
            $dates = [];
            $warnings = [];
            foreach (Fields::DATES as $f) {
                $cell = $get($f);
                $dates[$f] = Cells::date($cell, $year);
                if ($cell && $dates[$f] === null) {
                    $warnings[] = Fields::label($f).': "'.Cells::text($cell).'" không phải ngày, đã bỏ trống.';
                }
            }
            $task = Cells::text($get('task'));
            $channel = Cells::text($get('channel'));
            $workGroup = Cells::text($get('work_group'));
            $business = Cells::text($get('business'));
            $priority = Cells::text($get('priority'));
            $planKpi = Cells::number($get('plan_kpi'));
            $actualKpi = Cells::number($get('actual_kpi'));
            $hasDate = (bool) array_filter($dates);

            $isData = $sttIsNumber || $hasDate || ($task !== null && ($channel !== null || $workGroup !== null || $business !== null || $priority !== null || $planKpi !== null || $actualKpi !== null));
            if (! $isData) {
                $group = mb_substr(implode(' · ', array_slice($texts, 0, 2)), 0, 250);
                $last = [];
                $out[] = ['row' => $r + 1, 'type' => 'group', 'group' => $group, 'values' => ['name' => $group], 'warnings' => []];

                continue;
            }

            // Kênh / Nhóm việc / Nghiệp vụ trống (ô gộp dọc) → lấy theo dòng dữ liệu ngay trên trong cùng mục
            $text = ['channel' => $channel, 'work_group' => $workGroup, 'business' => $business];
            $carried = [];
            foreach (Fields::CARRIED as $f) {
                if ($text[$f] === null && isset($last[$f])) {
                    $text[$f] = $last[$f];
                    $carried[$f] = true;
                }
                if ($text[$f] !== null) {
                    $last[$f] = $text[$f];
                }
            }

            $planKpiText = Cells::text($get('plan_kpi'));
            $actualKpiText = Cells::text($get('actual_kpi'));
            foreach (['plan_kpi' => $planKpi, 'actual_kpi' => $actualKpi] as $f => $n) {
                if ($get($f) && $n === null) {
                    $warnings[] = Fields::label($f).': "'.Cells::text($get($f)).'" không phải số, không tính được % hoàn thành.';
                }
            }

            $values = [
                'stt' => $sttText,
                'channel' => $text['channel'],
                'channel_carried' => isset($carried['channel']),
                'work_group' => $text['work_group'],
                'business' => $text['business'],
                'carried' => array_keys($carried),
                'task' => $task,
                'priority' => $priority,
                'plan_start' => $dates['plan_start'],
                'plan_end' => $dates['plan_end'],
                'plan_kpi' => $planKpi,
                'plan_kpi_text' => $planKpi === null ? $planKpiText : null,
                'actual_start' => $dates['actual_start'],
                'actual_end' => $dates['actual_end'],
                'actual_kpi' => $actualKpi,
                'actual_kpi_text' => $actualKpi === null ? $actualKpiText : null,
            ];
            $values += self::compute($values);
            if ($values['plan_start'] && $values['plan_end'] && $values['plan_end'] < $values['plan_start']) {
                $warnings[] = 'Ngày hoàn thành dự kiến trước ngày bắt đầu dự kiến.';
            }

            $out[] = ['row' => $r + 1, 'type' => 'data', 'group' => $group, 'values' => $values, 'warnings' => $warnings];
        }

        return $out;
    }

    /**
     * Số ngày trễ, % hoàn thành, trạng thái.
     *
     * @return array{start_delay_days: ?int, end_delay_days: ?int, completion_percent: ?float, status: string}
     */
    public static function compute(array $v): array
    {
        $diff = fn (?string $actual, ?string $plan) => $actual && $plan
            ? (int) CarbonImmutable::parse($plan)->diffInDays(CarbonImmutable::parse($actual), false)
            : null;

        // % hoàn thành = KPI thực tế / KPI dự kiến (không đọc cột % KPIs trong file)
        $completion = null;
        if (($v['plan_kpi'] ?? 0) > 0 && ($v['actual_kpi'] ?? null) !== null) {
            $completion = round($v['actual_kpi'] / $v['plan_kpi'] * 100, 2);
        }
        if ($completion !== null) {
            $completion = max(0, min(999, $completion));
        }

        $status = match (true) {
            $v['actual_end'] !== null || ($completion !== null && $completion >= 100) => 'done',
            $v['actual_start'] !== null || ($completion !== null && $completion > 0) => 'in_progress',
            default => 'not_started',
        };

        return [
            'start_delay_days' => $diff($v['actual_start'] ?? null, $v['plan_start'] ?? null),
            'end_delay_days' => $diff($v['actual_end'] ?? null, $v['plan_end'] ?? null),
            'completion_percent' => $completion,
            'status' => $status,
        ];
    }
}
