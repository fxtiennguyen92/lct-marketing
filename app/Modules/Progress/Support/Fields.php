<?php

namespace App\Modules\Progress\Support;

/**
 * Các cột cần đọc từ file (theo đúng thứ tự trong file mẫu) và kiểu dữ liệu mong đợi.
 * Mẫu hiện tại: STT | Kênh | Nhóm việc | Nghiệp vụ | Công việc | Ưu tiên |
 *   Dự kiến: Ngày bắt đầu, Ngày hoàn thành, KPIs | Thực tế: Ngày bắt đầu, Ngày hoàn thành, Hoàn thành KPIs | % KPIs
 * (mẫu cũ ghi Start / Deadline / KPIs vẫn nhận được).
 * % hoàn thành không đọc từ file mà tự tính = KPI thực tế / KPI dự kiến.
 */
class Fields
{
    public const ALL = [
        'stt' => ['label' => 'STT', 'type' => 'number'],
        'channel' => ['label' => 'Kênh', 'type' => 'text'],
        'work_group' => ['label' => 'Nhóm việc', 'type' => 'text'],
        'business' => ['label' => 'Nghiệp vụ', 'type' => 'text'],
        'task' => ['label' => 'Công việc', 'type' => 'text'],
        'priority' => ['label' => 'Ưu tiên', 'type' => 'text'],
        'plan_start' => ['label' => 'Ngày bắt đầu (dự kiến)', 'type' => 'date'],
        'plan_end' => ['label' => 'Ngày hoàn thành (dự kiến)', 'type' => 'date'],
        'plan_kpi' => ['label' => 'KPIs (dự kiến)', 'type' => 'number'],
        'actual_start' => ['label' => 'Ngày bắt đầu (thực tế)', 'type' => 'date'],
        'actual_end' => ['label' => 'Ngày hoàn thành (thực tế)', 'type' => 'date'],
        'actual_kpi' => ['label' => 'Hoàn thành KPIs (thực tế)', 'type' => 'number'],
    ];

    public const DATES = ['plan_start', 'plan_end', 'actual_start', 'actual_end'];

    /** Cột chữ thường được gộp ô theo chiều dọc: ô trống lấy theo dòng dữ liệu ngay trên (trong cùng mục). */
    public const CARRIED = ['channel', 'work_group', 'business'];

    public static function label(string $field): string
    {
        return self::ALL[$field]['label'] ?? $field;
    }
}
