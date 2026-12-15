<?php

namespace App\Modules\MktPlan\Support;

use App\Models\Setting;

/** Model Gemini cho từng việc và trần chi phí ngày của module (lưu ở bảng settings, mặc định lấy từ config). */
class AiSettings
{
    public const TASKS = [
        'write' => ['label' => 'Viết bài nháp, viết lại', 'hint' => 'Khách đọc trực tiếp, nên chọn model viết tiếng Việt hay nhất.'],
        'structured' => ['label' => 'Brief, chiến lược, chiến dịch, lịch đăng', 'hint' => 'Kết quả theo khung có sẵn, ưu tiên nhanh và rẻ.'],
    ];

    public const BUDGET_SETTING = 'mktplan.daily_budget';

    public static function model(string $task): string
    {
        return (string) (Setting::get("mktplan.model.{$task}") ?: config("mktplan.gemini.models.{$task}"));
    }

    public static function setModel(string $task, ?string $model, ?int $userId): void
    {
        // Trùng mặc định thì không lưu, để đổi config là có hiệu lực
        Setting::put("mktplan.model.{$task}", $model === config("mktplan.gemini.models.{$task}") ? null : $model, $userId);
    }

    public static function dailyBudget(): float
    {
        $value = Setting::get(self::BUDGET_SETTING);

        return is_numeric($value) ? (float) $value : (float) config('mktplan.gemini.daily_budget_usd');
    }

    /** @return array{input: float, output: float}|null */
    public static function price(string $model): ?array
    {
        // Không dùng config("…prices.{$model}") vì tên model có dấu chấm
        return config('mktplan.gemini.prices', [])[$model] ?? null;
    }
}
