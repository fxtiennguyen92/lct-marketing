<?php

namespace App\Modules\Progress\Support;

/**
 * Các cột cần đọc từ file (theo đúng thứ tự trong file mẫu) và kiểu dữ liệu mong đợi.
 * % hoàn thành không đọc từ file mà tự tính = KPI thực tế / KPI dự kiến.
 */
class Fields
{
    public const ALL = [
        'stt' => ['label' => 'STT', 'type' => 'number'],
        'channel' => ['label' => 'Kênh', 'type' => 'text'],
        'task' => ['label' => 'Công việc', 'type' => 'text'],
        'priority' => ['label' => 'Ưu tiên', 'type' => 'text'],
        'plan_start' => ['label' => 'Start (dự kiến)', 'type' => 'date'],
        'plan_end' => ['label' => 'Deadline (dự kiến)', 'type' => 'date'],
        'plan_kpi' => ['label' => 'KPIs (dự kiến)', 'type' => 'number'],
        'actual_start' => ['label' => 'Start (thực tế)', 'type' => 'date'],
        'actual_end' => ['label' => 'Deadline (thực tế)', 'type' => 'date'],
        'actual_kpi' => ['label' => 'KPIs (thực tế)', 'type' => 'number'],
    ];

    public const DATES = ['plan_start', 'plan_end', 'actual_start', 'actual_end'];

    public static function label(string $field): string
    {
        return self::ALL[$field]['label'] ?? $field;
    }
}
