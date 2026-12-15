<?php

/*
|--------------------------------------------------------------------------
| Module Plan Marketing (gói "Plan Marketing", bật theo công ty)
|--------------------------------------------------------------------------
|
| Quản lý lập kế hoạch marketing dài hạn cho khách (Facebook, LinkedIn trang công ty, Blog),
| khách duyệt và bình luận trên dashboard. Kế hoạch đầy đủ: Project "Mkt" → claude/mkt-plan.md
|
*/

return [

    // Độ dài kế hoạch: chọn khi tạo từng kế hoạch (chọn nhanh hoặc nhập 1–12 tháng), mặc định 6.
    // Từ 6 tháng trở lên chia giai đoạn theo quý, ngắn hơn thì theo tháng.
    'plan_months' => [
        'default' => 6,
        'presets' => [3, 6, 12],
        'min' => 1,
        'max' => 12,
    ],

    /*
     * Gemini: dùng chung API key với Check SEO (Quản trị → Check SEO → Cấu hình AI), trần chi phí ngày riêng.
     * Model cho từng việc chọn ở Cài đặt → Plan Marketing; giá trị ở đây là mặc định.
     *   write       viết bài nháp, viết lại (cần tiếng Việt tự nhiên, giữ giọng thương hiệu)
     *   structured  tóm tắt website, brief/persona, chiến lược, chiến dịch, rải lịch (JSON theo khung)
     * Giá USD / 1 triệu token (kiểm tra 15/12/2026 ở ai.google.dev/gemini-api/docs/pricing, mức ≤ 200k token):
     * xem lại trước khi dùng, Google đổi model và giá thường xuyên.
     */
    'gemini' => [
        'models' => [
            'write' => env('MKTPLAN_GEMINI_WRITE_MODEL', 'gemini-3.1-pro-preview'),
            'structured' => env('MKTPLAN_GEMINI_MODEL', 'gemini-3.5-flash'),
        ],
        'choices' => [
            'gemini-3.1-pro-preview' => 'Gemini 3.1 Pro (preview), viết hay nhất, đắt nhất',
            'gemini-3.5-flash' => 'Gemini 3.5 Flash, nhanh, cân bằng',
            'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash-Lite, rẻ nhất',
        ],
        'prices' => [
            'gemini-3.1-pro-preview' => ['input' => 2.00, 'output' => 12.00],
            'gemini-3.5-flash' => ['input' => 1.50, 'output' => 9.00],
            'gemini-3.1-flash-lite' => ['input' => 0.25, 'output' => 1.50],
        ],
        'daily_budget_usd' => (float) env('MKTPLAN_DAILY_BUDGET_USD', 3),
        'timeout' => 120,
    ],
];
