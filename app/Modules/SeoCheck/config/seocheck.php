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
    'public_paths' => ['/', 'tieu-chi', 'checks', 'checks/*', 'r/*', 'robots.txt', 'sitemap.xml', 'up'],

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
        'Applebot' => ['vendor' => 'Apple (Siri, Spotlight, Apple Intelligence)', 'group' => 'search', 'probe' => false, 'ua' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Safari/605.1.15 (Applebot/0.1; +http://www.apple.com/go/applebot)'],
        'DuckAssistBot' => ['vendor' => 'DuckDuckGo (Duck.ai, DuckAssist)', 'group' => 'search', 'probe' => false, 'ua' => 'DuckAssistBot/1.2; (+http://duckduckgo.com/duckassistbot.html)'],
        'GPTBot' => ['vendor' => 'OpenAI', 'group' => 'training', 'probe' => false, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.3; +https://openai.com/gptbot'],
        'ClaudeBot' => ['vendor' => 'Anthropic', 'group' => 'training', 'probe' => false, 'ua' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)'],
        'Google-Extended' => ['vendor' => 'Google Gemini (huấn luyện)', 'group' => 'training', 'probe' => false, 'ua' => null],
        'Applebot-Extended' => ['vendor' => 'Apple (huấn luyện)', 'group' => 'training', 'probe' => false, 'ua' => null],
    ],

    /*
     * Gemini cho phần AI (chỉ Quản trị và Quản lý dùng, trên tên miền marketing).
     * API key nhập ở Quản trị → Check SEO (lưu mã hoá); GEMINI_API_KEY trong .env là dự phòng.
     * Giá USD / 1 triệu token (kiểm tra 14/12/2026 ở ai.google.dev/gemini-api/docs/pricing): xem lại khi đổi model.
     * Token "suy nghĩ" (thoughts) của Gemini tính giá như token đầu ra.
     * Grounding with Google Search: chỉ có ở gói trả phí; 5.000 prompt/tháng miễn phí (dùng chung các model Gemini 3),
     * sau đó 14 USD / 1.000 truy vấn. Chi phí ghi trong log tính theo giá sau miễn phí (ước tính trần).
     */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com'),
        'models' => [
            'grade' => env('SEOCHECK_GEMINI_MODEL', 'gemini-3.5-flash'),
            'lite' => env('SEOCHECK_GEMINI_LITE_MODEL', 'gemini-3.1-flash-lite'),
        ],
        'prices' => [
            'gemini-3.5-flash' => ['input' => 1.50, 'output' => 9.00],
            'gemini-3.1-flash-lite' => ['input' => 0.25, 'output' => 1.50],
        ],
        'search_price_per_1000' => 14.0,
        'timeout' => 90,
        // Trần chi phí mỗi ngày (USD); có thể đổi ở trang cấu hình
        'daily_budget_usd' => (float) env('SEOCHECK_DAILY_BUDGET_USD', 2),
        // Số câu hỏi kiểm tra độ hiện diện, và số lần hỏi lại mỗi câu (câu trả lời của AI thay đổi giữa các lần hỏi)
        'questions' => 5,
        'runs' => (int) env('SEOCHECK_VISIBILITY_RUNS', 3),
    ],

    /*
     * Ngưỡng của các tiêu chí: code kiểm tra (SiteAudit, ArticleAudit) và trang Tiêu chí (Support/Criteria) cùng đọc từ đây.
     * Phần lớn ngưỡng là quy ước của ngành SEO, không phải con số Google công bố (xem nguồn từng tiêu chí ở Criteria).
     */
    'thresholds' => [
        'raw_html_pass_chars' => 600,      // chữ trong NỘI DUNG CHÍNH của HTML gốc (không tính menu, footer): từ mức này là đạt
        'raw_html_warn_chars' => 150,      // dưới mức này (hoặc khung rỗng JavaScript): nên sửa mức nặng
        'site_title' => [15, 70],          // độ dài title trang chủ (ký tự)
        'article_title' => [25, 70],       // độ dài title bài viết (ký tự)
        'meta_description' => [50, 200],  // độ dài meta description (ký tự)
        'max_snippet_min' => 50,           // max-snippet nhỏ hơn (và khác -1): nên sửa
        'data_nosnippet_share' => 0.5,     // data-nosnippet che quá tỷ lệ này của nội dung chính: nên sửa
        'redirect_chain_max' => 1,         // nhiều lần chuyển hướng hơn: nên sửa
        'lastmod_same_min_urls' => 5,      // sitemap có từ chừng này link mà mọi lastmod giống hệt: lastmod không đáng tin
        'fast_topic_months' => 12,         // bài có giá/năm/quy định mà lâu hơn chừng này chưa cập nhật: chỉ nhắc (không trừ điểm)
        'internal_links_min' => 2,         // link nội bộ tối thiểu trong nội dung bài
        'short_article_words' => 300,      // chỉ để ghi chú, độ dài bài không tính điểm
        'knockout_cap' => 30,              // điểm tối đa khi website bị loại khỏi Google hoặc Bing
    ],

    /*
     * Trọng số khi tính điểm (tiêu chí không có ở đây: không tính điểm, chỉ để thông tin).
     * Nguyên tắc: chỉ tiêu chí dựa trên tài liệu chính thức mới có trọng số cao và mới có thể bị đánh "lỗi";
     * tiêu chí theo quy ước của ngành hoặc nghiên cứu AI search có trọng số thấp và nặng nhất là "nên sửa".
     * Trang Tiêu chí (check-seo/tieu-chi) hiện đúng các con số này.
     */
    'weights' => [
        // Theo tài liệu chính thức (Google, RFC 9309, tài liệu bot của OpenAI/Anthropic/Perplexity/Apple)
        'page_status' => 5,
        'home_status' => 5,
        'noindex' => 5,
        'snippet' => 5,
        'robots_search_bots' => 5,
        'robots_file' => 3,
        'bot_access' => 4,
        'https' => 3,
        'canonical' => 2,
        'viewport' => 2,
        'redirects' => 1,
        'sitemap' => 1,
        'organization_schema' => 1,
        'article_schema' => 1,
        'schema_consistency' => 1,
        'images_alt' => 1,
        // Nghiên cứu AI search: nội dung phải có trong HTML cho bot không chạy JavaScript
        'raw_html' => 3,
        // Quy ước của ngành: nhẹ
        'title' => 1,
        'meta_description' => 1,
        'h1' => 1,
        'trust_pages' => 1,
        'author' => 1,
        'freshness' => 1,
        'internal_links' => 1,
    ],

];
