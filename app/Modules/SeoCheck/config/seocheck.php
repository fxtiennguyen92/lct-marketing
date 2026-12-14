<?php

/*
|--------------------------------------------------------------------------
| Module SeoCheck: công cụ kiểm tra SEO cho thời AI search
|--------------------------------------------------------------------------
|
| Phần kỹ thuật chạy công khai trên tên miền riêng (SEOCHECK_PUBLIC_DOMAIN).
| Trên tên miền đó chỉ các đường dẫn của check-seo hoạt động; mọi route khác của
| LicorMarketing trả 404. Đường dẫn /check-seo trên tên miền marketing chuyển 301 về đây.
| Kế hoạch đầy đủ: Project "Mkt" → claude/seo-check-plan.md
|
*/

return [

    'enabled' => (bool) env('SEOCHECK_ENABLED', true),

    // Tên miền công khai của công cụ (không có https://)
    'public_domain' => env('SEOCHECK_PUBLIC_DOMAIN', 'check-seo.licortech.com'),

    // Đường dẫn cũ trên tên miền marketing, chuyển 301 về tên miền công khai
    'legacy_path' => 'check-seo',

    // Các đường dẫn được phép trên tên miền công khai (so khớp kiểu Request::is)
    'public_paths' => ['/', 'checks', 'checks/*', 'r/*', 'robots.txt', 'sitemap.xml', 'up'],

    // Tải trang của người dùng nhập (xem Support/SafeFetcher.php)
    'fetch' => [
        'connect_timeout' => 5,
        'timeout' => 10,
        'max_bytes' => 3 * 1024 * 1024,
        'max_redirects' => 5,
        'user_agent' => 'Mozilla/5.0 (compatible; LicorSEOCheck/1.0; +https://check-seo.licortech.com)',
        // User-Agent trình duyệt, dùng làm mốc so sánh khi thử truy cập bằng bot AI
        'browser_user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36',
    ],

    // Giới hạn lượt check công khai theo IP; cùng một link trong cache_hours giờ thì dùng lại kết quả cũ
    'limits' => [
        'per_hour' => (int) env('SEOCHECK_PER_HOUR', 10),
        'per_day' => (int) env('SEOCHECK_PER_DAY', 30),
        'cache_hours' => 24,
    ],

    /*
     * Bot AI cần kiểm tra. group: search = bot tìm kiếm/trích dẫn (chặn là mất hiển thị),
     * user = bot đọc trang khi người dùng hỏi, training = bot lấy dữ liệu huấn luyện (chặn không ảnh hưởng trích dẫn).
     * probe = có thử truy cập thật bằng User-Agent này để phát hiện tường lửa chặn.
     */
    'bots' => [
        'OAI-SearchBot' => ['vendor' => 'ChatGPT', 'group' => 'search', 'probe' => true, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.3; +https://openai.com/searchbot'],
        'ChatGPT-User' => ['vendor' => 'ChatGPT', 'group' => 'user', 'probe' => true, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot'],
        'Claude-SearchBot' => ['vendor' => 'Claude', 'group' => 'search', 'probe' => true, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-SearchBot/1.0; +https://www.anthropic.com)'],
        'Claude-User' => ['vendor' => 'Claude', 'group' => 'user', 'probe' => false, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +Claude-User@anthropic.com)'],
        'PerplexityBot' => ['vendor' => 'Perplexity', 'group' => 'search', 'probe' => true, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)'],
        'Perplexity-User' => ['vendor' => 'Perplexity', 'group' => 'user', 'probe' => false, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Perplexity-User/1.0; +https://perplexity.ai/perplexity-user)'],
        'Googlebot' => ['vendor' => 'Google (cả AI Overviews, AI Mode)', 'group' => 'search', 'probe' => true, 'ua' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
        'Bingbot' => ['vendor' => 'Bing, Copilot (và gián tiếp ChatGPT)', 'group' => 'search', 'probe' => true, 'ua' => 'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'],
        'GPTBot' => ['vendor' => 'OpenAI', 'group' => 'training', 'probe' => false, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.3; +https://openai.com/gptbot'],
        'ClaudeBot' => ['vendor' => 'Anthropic', 'group' => 'training', 'probe' => false, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)'],
        'Google-Extended' => ['vendor' => 'Google Gemini (huấn luyện)', 'group' => 'training', 'probe' => false, 'ua' => null],
    ],

    // Trọng số khi tính điểm (tiêu chí không có trong danh sách: trọng số 1; status "info" không tính điểm)
    'weights' => [
        'robots_search_bots' => 5,
        'bot_access' => 5,
        'noindex' => 5,
        'https' => 3,
        'raw_html' => 4,
        'sitemap' => 3,
        'robots_file' => 1,
        'organization_schema' => 2,
        'trust_pages' => 2,
        'title' => 2,
        'meta_description' => 1,
        'h1' => 2,
    ],

];
