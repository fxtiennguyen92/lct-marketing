<?php

/*
|--------------------------------------------------------------------------
| Cấu hình đồng bộ dữ liệu
|--------------------------------------------------------------------------
|
| final_after_days: dữ liệu của một ngày chỉ được coi là "chốt" (is_final = 1,
| không ghi đè nữa) sau số ngày này. Trước đó mỗi lần đồng bộ sẽ lấy lại và
| ghi đè, vì API còn cập nhật số liệu sau khi ngày kết thúc.
|
| Danh sách metric để trong config để khi Google/Meta đổi tên chỉ số, chỉ cần
| sửa ở đây. Metric nào API trả lỗi sẽ bị bỏ qua và ghi vào sync_runs.error,
| không làm hỏng cả lần đồng bộ.
|
*/

return [

    // Khoá bí mật cho đường dẫn /cron/{token} (cron qua web). Để trống = tắt đường dẫn này.
    'cron_token' => env('CRON_TOKEN', ''),

    'backfill_days' => (int) env('SYNC_BACKFILL_DAYS', 90),

    // Bật nếu mạng có IPv6 lỗi làm kết nối tới Google/Meta bị treo (hay gặp trên máy Windows)
    'force_ipv4' => (bool) env('INTEGRATIONS_FORCE_IPV4', false),

    'ga4' => [
        'final_after_days' => 3,
        'totals' => [
            'sessions', 'totalUsers', 'newUsers', 'engagedSessions', 'engagementRate',
            'userEngagementDuration', 'screenPageViews', 'keyEvents',
        ],
        'breakdowns' => [
            'sessionDefaultChannelGroup' => ['sessions', 'engagedSessions', 'keyEvents'],
            'deviceCategory' => ['sessions', 'keyEvents'],
            'landingPage' => ['sessions', 'engagedSessions', 'keyEvents'],
            'sessionSource' => ['sessions', 'keyEvents'],
            // Giờ trong ngày (00–23, theo múi giờ của property GA4) → widget "Giờ truy cập hiệu quả"
            'hour' => ['sessions', 'engagedSessions', 'keyEvents'],
        ],
        'breakdown_limit' => 200,

        // Traffic từ trợ lý AI (ChatGPT, Gemini, Claude, Perplexity…).
        // Một phiên được tính là "từ AI" khi GA4 xếp vào kênh AI Assistant (có từ 13/5/2026)
        // HOẶC nguồn khớp regex dưới đây: bắt thêm nền tảng GA4 chưa nhận diện (để ở Referral)
        // và cho phép lấy lùi dữ liệu trước ngày GA4 có kênh này.
        // Lưu ý: click từ AI Overviews / AI Mode của Google vẫn là google / organic, không nằm ở đây.
        'ai' => [
            'channel' => 'AI Assistant',
            'source_pattern' => 'chatgpt\\.com|openai\\.com|perplexity\\.ai|claude\\.ai|gemini\\.google|bard\\.google|copilot\\.microsoft\\.com|deepseek\\.com|grok\\.com|meta\\.ai|mistral\\.ai|you\\.com|phind\\.com|poe\\.com|notebooklm\\.google',
            // Lưu với tên chiều riêng (aiSessionSource, aiLandingPage) để không lẫn với breakdown toàn site
            'breakdowns' => [
                'aiSessionSource' => ['dimension' => 'sessionSource', 'metrics' => ['sessions', 'engagedSessions', 'keyEvents']],
                'aiLandingPage' => ['dimension' => 'landingPage', 'metrics' => ['sessions', 'engagedSessions', 'keyEvents']],
            ],
        ],
    ],

    'gsc' => [
        'final_after_days' => 5,
        // GSC có độ trễ ~2-3 ngày, ngày hôm nay luôn trống.
        'lag_days' => 2,
        'query_row_limit' => 5000,
        'page_row_limit' => 1000,
    ],

    'google_ads' => [
        // Phiên bản REST API (Google ra bản mới vài tháng một lần, bản cũ bị tắt sau khoảng 1 năm)
        'api_version' => env('GOOGLE_ADS_API_VERSION', 'v26'),
        // Không còn bắt buộc từ 9/2026 (quyền truy cập tính theo Cloud project của Service Account).
        // Chỉ điền nếu project vẫn dùng developer token cũ.
        'developer_token' => env('GOOGLE_ADS_DEVELOPER_TOKEN'),
        // Chuyển đổi được ghi về ngày click và còn cập nhật nhiều ngày sau → giữ cửa sổ ghi đè dài hơn GA4
        'final_after_days' => 14,
        // Từ khoá tìm kiếm (search terms): chỉ lấy các từ có click, tối đa số dòng này mỗi lần đồng bộ
        'search_term_limit' => 5000,
    ],

    'facebook' => [
        'final_after_days' => 3,
        'post_tracking_days' => 28,
        'page_metrics' => [
            'page_media_view',
            'page_total_media_view_unique',
            'page_post_engagements',
            'page_daily_follows_unique',
            'page_daily_unfollows_unique',
            'page_follows',
            // Video: lượt xem ≥ 3 giây và tổng thời gian xem (mili giây) → thời gian xem trung bình
            'page_video_views',
            'page_video_view_time',
        ],
        // Lượt xem ≥ 1 phút: Meta chỉ có ở cấp bài (video dài ≥ 60 giây) → cộng theo ngày trên các video đang theo dõi
        'video_60s_metric' => 'post_video_views_60s_excludes_shorter',
        'post_metrics' => [
            'post_media_view',
            'post_total_media_view_unique',
            'post_clicks',
        ],
    ],

    'instagram' => [
        'final_after_days' => 3,
        'post_tracking_days' => 28,
        'account_metrics' => [
            'views',
            'reach',
            'profile_views',
            'accounts_engaged',
            'total_interactions',
        ],
        'media_metrics' => [
            'views',
            'reach',
            'saved',
            'shares',
            'total_interactions',
        ],
    ],

];
