<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Mô tả các tiêu chí cho trang "Tiêu chí kiểm tra" (check-seo/tieu-chi).
 * Các con số đọc từ config('seocheck.thresholds') — cùng nguồn với code kiểm tra — nên đổi ngưỡng chỉ cần sửa config.
 *
 * Nguồn của từng tiêu chí:
 * - official: có trong tài liệu chính thức (Google Search Central, RFC 9309, tài liệu bot của OpenAI/Anthropic/Perplexity)
 * - convention: Google có nguyên tắc nhưng không cho con số; ngưỡng là quy ước của ngành SEO
 * - research: từ nghiên cứu của ngành về cách các AI trích nguồn; Google không yêu cầu
 */
class Criteria
{
    public const SOURCES = [
        'official' => ['Theo tài liệu chính thức', 'badge badge-success'],
        'convention' => ['Quy ước của ngành', 'badge badge-warning'],
        'research' => ['Từ nghiên cứu AI search', 'badge badge-accent'],
    ];

    private const L = [
        'robots' => ['Google: cách đọc robots.txt', 'https://developers.google.com/search/docs/crawling-indexing/robots/robots_txt'],
        'rfc' => ['RFC 9309 (chuẩn robots.txt)', 'https://www.rfc-editor.org/rfc/rfc9309'],
        'openai' => ['OpenAI: các bot', 'https://platform.openai.com/docs/bots'],
        'perplexity' => ['Perplexity: các bot', 'https://docs.perplexity.ai/guides/bots'],
        'noindex' => ['Google: chặn lập chỉ mục bằng noindex', 'https://developers.google.com/search/docs/crawling-indexing/block-indexing'],
        'http' => ['Google: mã HTTP và lỗi mạng', 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors'],
        'https' => ['Google: trải nghiệm trang (HTTPS)', 'https://developers.google.com/search/docs/appearance/page-experience'],
        'js' => ['Google: JavaScript và SEO', 'https://developers.google.com/search/docs/crawling-indexing/javascript/javascript-seo-basics'],
        'sitemap' => ['Google: sitemap', 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/overview'],
        'title' => ['Google: tiêu đề trên kết quả tìm kiếm', 'https://developers.google.com/search/docs/appearance/title-link'],
        'snippet' => ['Google: đoạn mô tả (snippet)', 'https://developers.google.com/search/docs/appearance/snippet'],
        'org' => ['Google: schema Organization', 'https://developers.google.com/search/docs/appearance/structured-data/organization'],
        'helpful' => ['Google: nội dung hữu ích, đáng tin', 'https://developers.google.com/search/docs/fundamentals/creating-helpful-content'],
        'faq' => ['Google: FAQ structured data', 'https://developers.google.com/search/docs/appearance/structured-data/faqpage'],
        'indexnow' => ['IndexNow', 'https://www.indexnow.org/'],
        'canonical' => ['Google: URL chính (canonical)', 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls'],
        'images' => ['Google: hình ảnh và alt', 'https://developers.google.com/search/docs/appearance/google-images'],
        'links' => ['Google: link thu thập được', 'https://developers.google.com/search/docs/crawling-indexing/links-crawlable'],
        'article' => ['Google: schema Article', 'https://developers.google.com/search/docs/appearance/structured-data/article'],
        'ai' => ['Google: tính năng AI và website', 'https://developers.google.com/search/docs/appearance/ai-features'],
    ];

    /** @return list<array{0: string, 1: string}> */
    private static function links(string ...$keys): array
    {
        return array_map(fn ($k) => self::L[$k], $keys);
    }

    /**
     * @return array<string, array{title: string, intro: string, items: list<array<string, mixed>>}>
     */
    public static function groups(): array
    {
        $t = config('seocheck.thresholds');
        [$siteMin, $siteMax] = $t['site_title'];
        [$artMin, $artMax] = $t['article_title'];
        [$metaMin, $metaMax] = $t['meta_description'];

        return [
            'website' => [
                'title' => 'Kiểm tra cả website',
                'intro' => 'Chạy khi bạn nhập tên miền hoặc trang chủ. Đây là những điều kiện kỹ thuật để Google và các AI tìm thấy, đọc được và tin website.',
                'items' => [
                    ['id' => 'robots_search_bots', 'source' => 'official', 'links' => self::links('robots', 'rfc', 'openai', 'perplexity'),
                        'title' => 'robots.txt với bot tìm kiếm và bot AI',
                        'what' => 'Đọc file robots.txt theo chuẩn RFC 9309 và xét từng bot: Googlebot, Bingbot, OAI-SearchBot và ChatGPT-User (ChatGPT), Claude-SearchBot và Claude-User (Claude), PerplexityBot và Perplexity-User (Perplexity).',
                        'standard' => 'Đạt: tất cả được phép vào. Nên sửa: chặn bot đọc trang khi người dùng hỏi (ChatGPT-User, Claude-User…). Lỗi: chặn bất kỳ bot tìm kiếm nào.',
                        'why' => 'Theo tài liệu của chính các hãng, bot tìm kiếm bị chặn thì trang không xuất hiện trong kết quả của công cụ đó. Lỗi này hay xảy ra khi copy mẫu robots.txt "chặn hết bot AI".'],
                    ['id' => 'robots_training_bots', 'source' => 'official', 'links' => self::links('openai'),
                        'title' => 'Bot lấy dữ liệu huấn luyện AI',
                        'what' => 'Xem robots.txt có chặn GPTBot, ClaudeBot, Google-Extended không.',
                        'standard' => 'Chỉ để thông tin, không tính điểm.',
                        'why' => 'Các hãng tách riêng bot huấn luyện và bot tìm kiếm. Chặn bot huấn luyện không ảnh hưởng việc được trích dẫn trong câu trả lời. Đây là lựa chọn của doanh nghiệp.'],
                    ['id' => 'robots_file', 'source' => 'official', 'links' => self::links('robots', 'http'),
                        'title' => 'robots.txt không bị lỗi',
                        'what' => 'Tải /robots.txt và xem mã trả về.',
                        'standard' => 'Đạt: có file. Nên sửa: không có file (Google coi như không giới hạn gì). Lỗi: lỗi máy chủ (5xx), mã 429 hoặc không kết nối được.',
                        'why' => 'Theo tài liệu Google, khi robots.txt trả lỗi máy chủ hoặc 429, Google tạm dừng thu thập cả website cho tới khi đọc được file. Tường lửa giới hạn tần suất hay gây ra lỗi 429 này.'],
                    ['id' => 'bot_access', 'source' => 'official', 'links' => self::links('http', 'openai'),
                        'title' => 'Tường lửa có chặn bot AI không',
                        'what' => 'Truy cập trang chủ bằng danh tính (User-Agent) của từng bot, rồi so với khi truy cập như trình duyệt.',
                        'standard' => 'Đạt: bot nhận được trang giống trình duyệt. Lỗi: bot tìm kiếm bị từ chối (403, 429, 503…), nhận trang captcha, hoặc nhận nội dung ít hơn hẳn.',
                        'why' => 'Trang trả lỗi cho bot thì không được lập chỉ mục. Cách đo là của công cụ (từ máy chủ kiểm tra, không phải IP thật của bot) nên kết quả mang tính tham khảo.'],
                    ['id' => 'noindex', 'source' => 'official', 'links' => self::links('noindex'),
                        'title' => 'Không chặn lập chỉ mục (noindex)',
                        'what' => 'Tìm "noindex" trong thẻ meta robots và header X-Robots-Tag.',
                        'standard' => 'Đạt: không có noindex. Lỗi: có noindex.',
                        'why' => 'Trang có noindex không xuất hiện trên Google, kể cả AI Overviews và AI Mode. Hay gặp khi quên tắt chế độ "ngăn công cụ tìm kiếm" sau khi làm xong website.'],
                    ['id' => 'https', 'source' => 'official', 'links' => self::links('https'),
                        'title' => 'HTTPS',
                        'what' => 'Trang chủ có chạy https:// không, và bản http:// có tự chuyển sang https:// không.',
                        'standard' => 'Đạt: https và có chuyển hướng. Nên sửa: http:// không chuyển hướng. Lỗi: chưa có https.',
                        'why' => 'HTTPS nằm trong hướng dẫn trải nghiệm trang của Google. Trình duyệt báo "Không bảo mật" với trang http.'],
                    ['id' => 'sitemap', 'source' => 'official', 'links' => self::links('sitemap'),
                        'title' => 'Sitemap',
                        'what' => 'Tìm sitemap khai báo trong robots.txt hoặc ở các địa chỉ thường gặp (/sitemap.xml, /sitemap_index.xml, /wp-sitemap.xml), đếm số link và ngày cập nhật.',
                        'standard' => "Đạt: có sitemap, khai báo trong robots.txt, cập nhật trong {$t['sitemap_max_age_months']} tháng gần đây. Nên sửa: thiếu một trong các ý trên, hoặc không có sitemap.",
                        'why' => 'Google khuyên dùng sitemap, nhưng cũng nói website nhỏ, liên kết tốt có thể không cần, nên thiếu sitemap chỉ là "nên sửa". Mốc '.$t['sitemap_max_age_months'].' tháng là quy ước của công cụ.'],
                    ['id' => 'raw_html', 'source' => 'research', 'links' => self::links('js'),
                        'title' => 'Nội dung có sẵn trong HTML',
                        'what' => 'Đếm chữ trong HTML gốc, tức thứ bot nhìn thấy khi không chạy JavaScript.',
                        'standard' => "Đạt: từ {$t['raw_html_pass_chars']} ký tự chữ. Nên sửa: ít hơn, hoặc trang là khung rỗng của ứng dụng JavaScript (React, Vue, Next…).",
                        'why' => 'Googlebot có chạy JavaScript, nhưng theo các nghiên cứu của ngành, bot của ChatGPT, Claude, Perplexity thường không chạy. Nội dung chỉ hiện sau khi chạy JavaScript thì với chúng là trang trắng.'],
                    ['id' => 'title', 'source' => 'convention', 'links' => self::links('title'),
                        'title' => 'Tiêu đề trang (title)',
                        'what' => 'Trang có title không, và dài bao nhiêu ký tự.',
                        'standard' => "Lỗi: không có title (Google khuyên mọi trang đều có). Nên sửa: ngắn hơn {$siteMin} hoặc dài hơn {$siteMax} ký tự.",
                        'why' => 'Google không giới hạn độ dài title. Khoảng độ dài là quy ước để title không bị cắt khi hiển thị và đủ nói rõ trang về gì.'],
                    ['id' => 'meta_description', 'source' => 'convention', 'links' => self::links('snippet'),
                        'title' => 'Mô tả trang (meta description)',
                        'what' => 'Trang có meta description không, và dài bao nhiêu ký tự.',
                        'standard' => "Đạt: {$metaMin}–{$metaMax} ký tự. Nên sửa: thiếu, ngắn hoặc dài hơn.",
                        'why' => 'Google khuyên viết mô tả riêng cho từng trang nhưng không giới hạn độ dài. Không có mô tả thì Google và AI tự trích một đoạn bất kỳ.'],
                    ['id' => 'h1', 'source' => 'convention', 'links' => [],
                        'title' => 'Thẻ H1',
                        'what' => 'Đếm số thẻ H1.',
                        'standard' => 'Đạt: đúng một H1. Nên sửa: không có hoặc nhiều hơn một.',
                        'why' => 'Google không bắt buộc số lượng H1. Một H1 rõ ràng là quy ước giúp người đọc và máy nhận ra chủ đề chính.'],
                    ['id' => 'organization_schema', 'source' => 'official', 'links' => self::links('org'),
                        'title' => 'Schema doanh nghiệp (Organization, LocalBusiness)',
                        'what' => 'Tìm dữ liệu có cấu trúc mô tả doanh nghiệp, và mục "sameAs" trỏ tới các trang mạng xã hội chính thức.',
                        'standard' => 'Đạt: có schema và có sameAs. Nên sửa: thiếu schema hoặc thiếu sameAs.',
                        'why' => 'Theo tài liệu Google, schema Organization giúp Google hiểu thông tin doanh nghiệp (tên, logo, liên hệ). Không bắt buộc nên nặng nhất là "nên sửa".'],
                    ['id' => 'trust_pages', 'source' => 'convention', 'links' => self::links('helpful'),
                        'title' => 'Trang Giới thiệu, Liên hệ, Chính sách',
                        'what' => 'Tìm link tới ba loại trang này từ trang chủ.',
                        'standard' => 'Đạt: có đủ ba. Nên sửa: thiếu trang nào.',
                        'why' => 'Hướng dẫn nội dung hữu ích của Google khuyên làm rõ ai đứng sau website. Ba trang cụ thể này là cách làm phổ biến của ngành.'],
                    ['id' => 'faq_schema', 'source' => 'official', 'links' => self::links('faq'),
                        'title' => 'FAQ schema',
                        'what' => 'Ghi nhận nếu trang có FAQ schema.',
                        'standard' => 'Chỉ để thông tin, không tính điểm.',
                        'why' => 'Từ 7/5/2026 Google không còn hiển thị kết quả FAQ dạng xổ xuống. Không cần gỡ, nhưng cũng không cần thêm mới.'],
                    ['id' => 'indexnow', 'source' => 'official', 'links' => self::links('indexnow'),
                        'title' => 'IndexNow',
                        'what' => 'Hướng dẫn bật IndexNow (không kiểm tra tự động được).',
                        'standard' => 'Chỉ để thông tin, không tính điểm.',
                        'why' => 'IndexNow báo cho Bing và một số công cụ khác ngay khi bạn đăng hoặc sửa bài. Google không dùng IndexNow.'],
                ],
            ],
            'article' => [
                'title' => 'Kiểm tra bài viết và blog',
                'intro' => 'Chạy khi bạn dán link một bài viết. Với trang danh sách blog, công cụ lấy 5 bài mới nhất, chấm từng bài rồi gộp theo tiêu chí. Bài viết cũng được kiểm tra noindex, title, mô tả, H1 và robots.txt cho đúng đường dẫn của bài, theo cùng tiêu chuẩn như trên (title bài viết: '.$artMin.'–'.$artMax.' ký tự).',
                'items' => [
                    ['id' => 'canonical', 'source' => 'official', 'links' => self::links('canonical'),
                        'title' => 'Thẻ canonical',
                        'what' => 'Bài có thẻ canonical không, và canonical có trỏ về chính bài không.',
                        'standard' => 'Đạt: trỏ về chính bài. Nên sửa: thiếu, hoặc trỏ sang trang khác.',
                        'why' => 'Theo tài liệu Google, canonical cho biết link nào là bản chính khi một nội dung có nhiều link.'],
                    ['id' => 'word_count', 'source' => 'convention', 'links' => self::links('helpful'),
                        'title' => 'Độ dài bài',
                        'what' => 'Đếm số chữ (âm tiết) trong phần nội dung chính, không tính menu, chân trang, cột bên.',
                        'standard' => "Chỉ để thông tin, không tính điểm. Bài dưới {$t['short_article_words']} chữ có ghi chú nhắc kiểm tra xem đã trả lời trọn câu hỏi chưa.",
                        'why' => 'Google nhiều lần khẳng định số chữ không phải yếu tố xếp hạng: viết dài hay ngắn tuỳ người đọc cần.'],
                    ['id' => 'headings', 'source' => 'research', 'links' => self::links('ai'),
                        'title' => 'Tiêu đề phụ dạng câu hỏi',
                        'what' => 'Đếm các tiêu đề H2, H3 và xem có tiêu đề nào là câu hỏi không (có dấu ?, hoặc dạng "là gì", "tại sao", "bao nhiêu", "có nên"…).',
                        'standard' => 'Đạt: có ít nhất một tiêu đề dạng câu hỏi. Nên sửa: không có tiêu đề phụ, hoặc không có tiêu đề nào là câu hỏi.',
                        'why' => 'Từ nghiên cứu về cách ChatGPT, Perplexity chọn đoạn để trích, và giúp người đọc lướt bài. Google nói không cần tối ưu riêng cho tính năng AI của Google, nên tiêu chí này có trọng số thấp.'],
                    ['id' => 'structure', 'source' => 'research', 'links' => [],
                        'title' => 'Bảng và danh sách',
                        'what' => 'Đếm bảng và danh sách trong bài.',
                        'standard' => 'Có thì đạt; không có thì chỉ ghi thông tin, không trừ điểm.',
                        'why' => 'Theo các nghiên cứu của ngành, AI hay lấy nguyên bảng so sánh hoặc danh sách các bước để trả lời.'],
                    ['id' => 'author', 'source' => 'convention', 'links' => self::links('helpful'),
                        'title' => 'Tác giả',
                        'what' => 'Tìm tên tác giả trong schema, thẻ meta hoặc phần ghi tên trên bài.',
                        'standard' => 'Đạt: có tên tác giả. Nên sửa: không có.',
                        'why' => 'Hướng dẫn nội dung hữu ích của Google khuyên cho người đọc biết ai viết bài.'],
                    ['id' => 'freshness', 'source' => 'convention', 'links' => self::links('article'),
                        'title' => 'Ngày đăng và ngày cập nhật',
                        'what' => 'Tìm ngày đăng, ngày cập nhật trong schema, thẻ meta hoặc thẻ time.',
                        'standard' => "Đạt: có ngày, và lần cập nhật gần nhất trong {$t['freshness_months']} tháng. Nên sửa: không có ngày, hoặc lâu hơn.",
                        'why' => 'Google khuyên ghi rõ ngày đăng, ngày cập nhật. Mốc '.$t['freshness_months'].' tháng là quy ước của công cụ, nhất là với bài có giá, số liệu, quy định.'],
                    ['id' => 'images_alt', 'source' => 'official', 'links' => self::links('images'),
                        'title' => 'Mô tả ảnh (alt)',
                        'what' => 'Đếm ảnh trong bài và số ảnh thiếu alt.',
                        'standard' => 'Đạt: mọi ảnh đều có alt. Nên sửa: có ảnh thiếu alt. Bài không có ảnh: chỉ ghi thông tin.',
                        'why' => 'Theo tài liệu Google, alt giúp Google hiểu nội dung ảnh. Bot không nhìn được ảnh, chỉ đọc được phần alt.'],
                    ['id' => 'internal_links', 'source' => 'convention', 'links' => self::links('links'),
                        'title' => 'Link nội bộ',
                        'what' => 'Đếm link từ nội dung bài tới trang khác trong cùng website.',
                        'standard' => "Đạt: từ {$t['internal_links_min']} link. Nên sửa: ít hơn.",
                        'why' => 'Google dùng link để tìm và hiểu trang. Con số tối thiểu là quy ước của công cụ.'],
                    ['id' => 'article_schema', 'source' => 'official', 'links' => self::links('article'),
                        'title' => 'Schema của trang',
                        'what' => 'Tìm schema phù hợp với loại trang (Article, BlogPosting, Product…).',
                        'standard' => 'Đạt: có. Nên sửa: không có.',
                        'why' => 'Theo tài liệu Google, schema Article giúp Google hiểu tiêu đề, tác giả, ngày đăng. Google cũng nói không cần schema đặc biệt để xuất hiện trong AI Overviews, AI Mode.'],
                ],
            ],
            'ai' => [
                'title' => 'Phân tích bằng AI',
                'intro' => 'Dành cho khách hàng của Licortech, chạy bằng Gemini trong hệ thống LiMar. Phần này không tính vào điểm.',
                'items' => [
                    ['id' => 'ai_content', 'source' => 'research', 'links' => self::links('helpful'),
                        'title' => 'Chấm nội dung và gợi ý viết lại',
                        'what' => 'Gemini đọc trang chủ hoặc từng bài, chấm 5 tiêu chí theo thang 10. Bài viết: trả lời thẳng, đoạn văn tự đứng được, số liệu và bằng chứng, kinh nghiệm riêng, cấu trúc dễ trích. Trang chủ: nói rõ làm gì, cho ai, ở đâu; thông tin cụ thể; bằng chứng tin cậy; trả lời câu khách hay hỏi; lời kêu gọi hành động.',
                        'standard' => 'Kết quả gồm 3 đoạn yếu nhất kèm bản viết lại, câu hỏi còn thiếu, nội dung nên bổ sung, gợi ý title và mô tả. AI không bịa số liệu: chỗ cần thông tin thật được để trống dạng [điền: …].',
                        'why' => 'Bộ tiêu chí dựa trên hướng dẫn nội dung hữu ích của Google (kinh nghiệm thật, thông tin đáng tin) và nghiên cứu về cách các AI chọn đoạn để trích. Đây là gợi ý để biên tập, không phải điều kiện bắt buộc.'],
                    ['id' => 'ai_visibility', 'source' => 'research', 'links' => self::links('ai'),
                        'title' => 'Độ hiện diện trên Gemini / Google AI',
                        'what' => 'Gemini đặt câu hỏi như khách hàng thật (không chứa tên thương hiệu), rồi hỏi Gemini có tìm kiếm Google, xem website có nằm trong nguồn trích dẫn, thương hiệu có được nhắc tên không, và đối thủ nào đang được trích dẫn.',
                        'standard' => 'Kết quả: số câu trả lời có trích dẫn website và số câu có nhắc tên thương hiệu.',
                        'why' => 'Là ước lượng cho Google AI (AI Overviews, AI Mode), không phải ChatGPT. Câu trả lời của AI thay đổi theo từng lần hỏi, nên theo dõi định kỳ thay vì xem một lần.'],
                ],
            ],
        ];
    }
}
