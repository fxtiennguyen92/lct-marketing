<?php

/*
|--------------------------------------------------------------------------
| Module Radar: trend, đối thủ và gợi ý nội dung
|--------------------------------------------------------------------------
|
| Dữ liệu do chương trình radar (repo lct-marketing-radar, chạy trên PC hoặc VPS)
| thu thập rồi đẩy lên qua /radar-api. Web chỉ lưu, hiển thị và xử lý các thao tác
| AI tương tác (viết lại ý tưởng, thử nghiệm).
|
*/

return [

    // Tắt hẳn module (ẩn menu, tắt API). Dữ liệu trong DB giữ nguyên.
    'enabled' => (bool) env('RADAR_ENABLED', true),

    // Khách hàng (user thường) có thấy Radar của công ty mình không, khi công ty đã được bật module.
    // false = chỉ quản trị viên thấy (giai đoạn thử nghiệm).
    'customer_access' => (bool) env('RADAR_CUSTOMER_ACCESS', false),

    // Khoá bí mật dùng chung với radar để ký request (HMAC-SHA256). Để trống = tắt /radar-api.
    'secret' => env('RADAR_SECRET', ''),

    // Request lệch giờ quá số giây này bị từ chối (chống gửi lại request cũ).
    'signature_tolerance' => 300,

    // Web chỉ giữ dữ liệu thô trong số ngày này; kho đầy đủ nằm ở máy chạy radar.
    'raw_retention_days' => (int) env('RADAR_RAW_RETENTION_DAYS', 90),

    // Quá số giờ này không nhận được lần chạy thành công nào → cảnh báo trên trang admin và gửi mail.
    'stale_after_hours' => (int) env('RADAR_STALE_AFTER_HOURS', 30),
    'alert_email' => env('RADAR_ALERT_EMAIL'),

    // Số bản ghi tối đa mỗi request gửi lên (radar tự chia lô theo số này).
    'max_batch' => 500,

    /*
    | AI dùng trực tiếp trên web (viết lại ý tưởng, trang Thử nghiệm).
    | API key nhập ở Radar → Cấu hình (mã hoá trong DB), hoặc đặt ANTHROPIC_API_KEY.
    */
    'ai' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'models' => [
            'fast' => env('RADAR_MODEL_FAST', 'claude-haiku-5-5'),
            'writer' => env('RADAR_MODEL_WRITER', 'claude-sonnet-5-5'),
        ],
        // Giá USD cho 1 triệu token, để tính chi phí trong nhật ký AI. Kiểm tra lại giá hiện hành
        // ở trang giá của Anthropic rồi điền; để null thì nhật ký chỉ hiện số token.
        'prices' => [
            // 'claude-haiku-5-5' => ['input' => 1.0, 'output' => 5.0, 'cache_read' => 0.1],
        ],
    ],

    /*
    | Nhãn hiển thị cho từng nguồn và loại dữ liệu thô. Nguồn mới chưa khai báo ở đây vẫn hiện,
    | chỉ là dùng tên kỹ thuật và cột mặc định.
    |
    | columns: [nhãn => đường dẫn trong payload (dấu chấm)]
    | series:  đường dẫn tới mảng điểm [{time|date, value}] để vẽ biểu đồ khi mở một bản ghi
    */
    'sources' => [
        'creative_center' => [
            'label' => 'TikTok Creative Center',
            'icon' => 'ti-brand-tiktok',
            'kinds' => [
                'hashtag' => ['label' => 'Hashtag', 'columns' => ['Hạng' => 'rank', 'Bài đăng' => 'publish_cnt', 'Lượt xem' => 'video_views', 'Ngành' => 'industry_info.value', 'Kỳ' => '_period'], 'series' => 'trend'],
                'song' => ['label' => 'Bài nhạc', 'columns' => ['Hạng' => 'rank', 'Tác giả' => 'author', 'Thời lượng' => 'duration', 'Kỳ' => '_period'], 'series' => 'trend'],
                'creator' => ['label' => 'Creator', 'columns' => ['Người theo dõi' => 'follower_cnt', 'Lượt thích' => 'liked_cnt', 'Quốc gia' => 'country_code']],
                'video' => ['label' => 'Video', 'columns' => ['Thời lượng' => 'duration', 'Quốc gia' => 'country_code', 'Link' => 'item_url']],
                'top_ad' => ['label' => 'Top Ads', 'columns' => ['Thương hiệu' => 'brand_name', 'CTR' => 'ctr', 'Lượt thích' => 'like', 'Ngành' => 'industry_key']],
                'keyword' => ['label' => 'Keyword Insights', 'columns' => ['CTR' => 'ctr', 'CVR' => 'cvr', 'Lượt nhắc' => 'post', 'Chi phí' => 'cost']],
            ],
        ],
        'google_trends' => [
            'label' => 'Google Trends',
            'icon' => 'ti-brand-google',
            'kinds' => [
                'interest' => ['label' => 'Mức quan tâm theo thời gian', 'columns' => ['Từ khoá' => 'keyword', 'Vùng' => 'geo', 'Trung bình' => 'average', 'Gần nhất' => 'latest'], 'series' => 'points'],
                'rising_query' => ['label' => 'Truy vấn tăng mạnh', 'columns' => ['Từ khoá gốc' => 'seed', 'Mức tăng' => 'formatted_value', 'Vùng' => 'geo']],
                'top_query' => ['label' => 'Truy vấn hàng đầu', 'columns' => ['Từ khoá gốc' => 'seed', 'Điểm' => 'value', 'Vùng' => 'geo']],
                'region' => ['label' => 'Theo tỉnh/thành', 'columns' => ['Từ khoá' => 'keyword', 'Tỉnh/thành' => 'geo_name', 'Điểm' => 'value']],
            ],
        ],
        'autocomplete' => [
            'label' => 'Gợi ý tìm kiếm',
            'icon' => 'ti-search',
            'kinds' => [
                'google' => ['label' => 'Google', 'columns' => ['Từ khoá gốc' => 'seed', 'Vị trí' => 'position', 'Mới' => 'is_new']],
                'youtube' => ['label' => 'YouTube', 'columns' => ['Từ khoá gốc' => 'seed', 'Vị trí' => 'position', 'Mới' => 'is_new']],
                'tiktok' => ['label' => 'TikTok', 'columns' => ['Từ khoá gốc' => 'seed', 'Vị trí' => 'position', 'Mới' => 'is_new']],
                'shopee' => ['label' => 'Shopee', 'columns' => ['Từ khoá gốc' => 'seed', 'Vị trí' => 'position', 'Mới' => 'is_new']],
            ],
        ],
        'youtube' => [
            'label' => 'YouTube',
            'icon' => 'ti-brand-youtube',
            'kinds' => [
                'trending' => ['label' => 'Thịnh hành tại Việt Nam', 'columns' => ['Kênh' => 'channel_title', 'Lượt xem' => 'view_count', 'Thích' => 'like_count', 'Đăng lúc' => 'published_at']],
                'keyword_video' => ['label' => 'Video theo từ khoá', 'columns' => ['Từ khoá' => 'keyword', 'Kênh' => 'channel_title', 'Lượt xem' => 'view_count', 'Đăng lúc' => 'published_at']],
            ],
        ],
        'ad_library' => [
            'label' => 'Facebook Ad Library',
            'icon' => 'ti-brand-meta',
            'kinds' => [
                'ad' => ['label' => 'Quảng cáo', 'columns' => ['Trang' => 'page_name', 'Tìm theo' => 'query', 'Bắt đầu' => 'start_date', 'Số ngày chạy' => 'days_running', 'Số phiên bản' => 'collation_count', 'Nền tảng' => 'platforms']],
            ],
        ],
        'news' => [
            'label' => 'Báo chí',
            'icon' => 'ti-news',
            'kinds' => [
                'article' => ['label' => 'Bài báo', 'columns' => ['Nguồn' => 'feed_title', 'Đăng lúc' => 'published_at', 'Khớp từ khoá' => 'matched']],
            ],
        ],
        'tiktok' => [
            'label' => 'TikTok (cần IP Việt Nam)',
            'icon' => 'ti-brand-tiktok',
            'kinds' => [
                'hashtag_stats' => ['label' => 'Số liệu hashtag ngách', 'columns' => ['Lượt xem' => 'view_count', 'Số video' => 'video_count'], 'series' => 'points'],
            ],
        ],
        'shopee' => [
            'label' => 'Shopee (cần IP Việt Nam)',
            'icon' => 'ti-shopping-cart',
            'kinds' => [],
        ],
    ],

    // Loại nguồn cấu hình được ở 3 tầng (hệ thống / ngành / công ty)
    'source_types' => [
        'keyword' => 'Từ khoá (Google Trends, gợi ý tìm kiếm, YouTube)',
        'hashtag' => 'Hashtag TikTok ngách',
        'rss' => 'RSS báo chí',
        'ad_query' => 'Từ khoá tìm trong Ad Library',
        'ad_page' => 'Trang Facebook theo dõi quảng cáo (ID hoặc link)',
        'cc_industry' => 'Ngành trên Creative Center (ID ngành)',
        'exclude' => 'Loại trừ (từ hoặc tên miền không muốn thấy)',
    ],

];
