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
        ],
        'breakdown_limit' => 200,
    ],

    'gsc' => [
        'final_after_days' => 5,
        // GSC có độ trễ ~2-3 ngày, ngày hôm nay luôn trống.
        'lag_days' => 2,
        'query_row_limit' => 5000,
        'page_row_limit' => 1000,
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
