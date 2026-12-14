<?php

namespace App\Modules\SeoCheck\Support;

use App\Modules\SeoCheck\Models\SeoCheck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Kiểm tra cấp toàn website (chế độ "Website"), chia thành các bước chạy riêng để không vượt giới hạn thời gian của PHP
 * trên hosting chia sẻ. Mỗi bước trả về danh sách tiêu chí (Check::make) và dữ liệu phụ (meta) cho bước sau.
 */
class SiteAudit
{
    public const STEPS = [
        'home' => 'Tải trang chủ và đọc HTML',
        'robots' => 'Đọc robots.txt và quyền của bot AI',
        'sitemap' => 'Tìm sitemap',
        'bots' => 'Thử truy cập bằng bot AI (phát hiện tường lửa chặn)',
    ];

    /** Dấu hiệu trang thử thách/captcha của tường lửa (Cloudflare, Sucuri, Imperva…) */
    private const CHALLENGE_MARKERS = ['cf-chl', 'challenge-platform', '<title>just a moment', '<title>attention required', '<title>access denied', 'sucuri website firewall', 'incapsula incident', 'ddos-guard'];

    public function __construct(private SafeFetcher $fetcher, private PageChecks $page) {}

    /**
     * @param  array<string, mixed>  $meta  dữ liệu phụ do các bước trước để lại
     * @return array{checks: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function run(SeoCheck $check, string $step, array $meta): array
    {
        @set_time_limit(120);

        return match ($step) {
            'home' => $this->home($check),
            'robots' => $this->robots($meta['origin'] ?? self::origin($check->url), $meta['path'] ?? '/'),
            'sitemap' => $this->sitemap($meta['origin'] ?? self::origin($check->url), $meta['sitemaps'] ?? []),
            'bots' => $this->bots($check, $meta),
        };
    }

    public static function origin(string $url): string
    {
        $p = parse_url($url);

        return ($p['scheme'] ?? 'https').'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '').'/';
    }

    // ---------------------------------------------------------------- Bước 1: trang chủ

    private function home(SeoCheck $check): array
    {
        $origin = self::origin($check->url);
        $res = $this->fetcher->fetch($origin, ['user_agent' => config('seocheck.fetch.browser_user_agent')]);
        $finalOrigin = $res->status ? self::origin($res->url) : $origin;

        Cache::put(self::cacheKey($check), [
            'status' => $res->status,
            'length' => strlen($res->body),
            'challenge' => self::looksLikeChallenge($res->body),
        ], now()->addHour());

        $meta = ['origin' => $finalOrigin, 'home_status' => $res->status];
        $checks = [];

        if (! $res->ok()) {
            $checks[] = Check::make('home_status', Check::FAIL, 'Không tải được trang chủ',
                $res->status === 0 ? (string) $res->error : "Trang chủ trả về mã lỗi HTTP {$res->status}.",
                'Kiểm tra website có đang hoạt động không. Nếu website chặn truy cập từ máy chủ nước ngoài, các bot AI (đặt ở Mỹ) cũng sẽ bị chặn.');

            return ['checks' => $checks, 'meta' => $meta];
        }

        $doc = new HtmlDoc($res->body, $res->url);
        if ($soft = PageChecks::softNotFound($doc, 'home_status')) {
            return ['checks' => [$soft], 'meta' => $meta];
        }

        $checks[] = $this->https($res);
        $checks[] = PageChecks::redirects($res, $origin);
        $meta['pages'] = [['url' => $res->url, 'title' => $doc->title()]];
        $meta['title'] = $doc->title();
        $robots = PageChecks::robotsDirectives($doc, $res);
        $checks[] = str_contains($robots, 'noindex')
            ? Check::make('noindex', Check::FAIL, 'Trang chủ đang chặn lập chỉ mục (noindex)', "Thẻ robots: \"{$robots}\". Google, Bing và các AI search sẽ không đưa trang này vào kết quả.", 'Gỡ "noindex" khỏi thẻ <meta name="robots"> hoặc header X-Robots-Tag. Với WordPress: Cài đặt → Đọc → bỏ chọn "Ngăn chặn các công cụ tìm kiếm…".')
            : Check::make('noindex', Check::PASS, 'Trang chủ cho phép lập chỉ mục', 'Không có thẻ noindex.');

        $checks[] = PageChecks::snippet($doc, $res);
        $checks[] = $this->page->canonical($doc, $res->url, home: true);
        $checks[] = PageChecks::viewport($doc);
        $checks[] = $this->rawHtml($doc);
        $checks[] = $this->title($doc);
        $checks[] = $this->metaDescription($doc);
        $checks[] = $this->h1($doc);
        $checks[] = $this->organizationSchema($doc);
        $checks[] = $this->trustPages($doc, $finalOrigin);
        $checks[] = $this->webmasterTools($doc);

        if (in_array('FAQPage', $doc->schemaTypes(), true)) {
            $checks[] = Check::make('faq_schema', Check::INFO, 'Có FAQ schema',
                'Từ 7/5/2026 Google không còn hiển thị kết quả FAQ dạng xổ xuống. Không cần gỡ (không gây hại), nhưng cũng không còn tác dụng hiển thị, và không làm tăng khả năng được AI trích dẫn.',
                'Giữ nguyên phần hỏi đáp hiển thị trên trang: đây vẫn là dạng nội dung AI dễ lấy.');
        }

        return ['checks' => $checks, 'meta' => $meta];
    }

    private function https(FetchResult $res): array
    {
        if (! str_starts_with($res->url, 'https://')) {
            return Check::make('https', Check::FAIL, 'Website chưa dùng HTTPS', 'Trang chủ đang chạy ở http://, trình duyệt sẽ báo "Không bảo mật".', 'Cài chứng chỉ SSL (thường miễn phí ở nhà cung cấp hosting) và chuyển hướng 301 mọi trang http:// sang https://.');
        }

        $host = parse_url($res->url, PHP_URL_HOST);
        try {
            $plain = $this->fetcher->fetch("http://{$host}/", ['follow' => false, 'timeout' => 6, 'max_bytes' => 4096]);
        } catch (UnsafeUrlException) {
            $plain = null;
        }
        $location = $plain?->header('location') ?? '';
        if ($plain && $plain->status >= 300 && $plain->status < 400 && str_starts_with(strtolower($location), 'https://')) {
            return Check::make('https', Check::PASS, 'Website dùng HTTPS', 'Bản http:// tự chuyển sang https://.');
        }
        if ($plain && $plain->status === 0) {
            return Check::make('https', Check::PASS, 'Website dùng HTTPS', 'Bản http:// không mở được, website chỉ chạy https://.');
        }

        return Check::make('https', Check::WARN, 'Bản http:// chưa chuyển sang https://', 'Truy cập http://'.$host.'/ không được chuyển hướng sang https://, nên có thể bị trùng nội dung giữa hai phiên bản.', 'Thêm chuyển hướng 301 từ http:// sang https:// (trong .htaccess, cấu hình hosting hoặc Cloudflare).');
    }

    /** Nhắc xác minh Bing Webmaster Tools và bật tính năng AI trong Search Console (không tính điểm). */
    private function webmasterTools(HtmlDoc $doc): array
    {
        $bing = $doc->hasVerification('msvalidate.01');
        $google = $doc->hasVerification('google-site-verification');
        $items = [
            ['label' => 'Bing Webmaster Tools', 'status' => $bing ? Check::PASS : Check::INFO, 'note' => $bing ? 'Có thẻ xác minh msvalidate.01' : 'Không thấy thẻ xác minh (có thể đã xác minh bằng cách khác)'],
            ['label' => 'Google Search Console', 'status' => $google ? Check::PASS : Check::INFO, 'note' => $google ? 'Có thẻ google-site-verification' : 'Không thấy thẻ xác minh (có thể đã xác minh bằng DNS)'],
        ];

        return Check::make('webmaster_tools', Check::INFO, 'Bing Webmaster Tools và Google Search Console',
            'Công cụ không đăng nhập được vào tài khoản của bạn nên chỉ nhắc việc cần tự kiểm tra. ChatGPT search và Copilot dựa nhiều vào dữ liệu của Bing; Google yêu cầu website được bật cho các tính năng AI tạo sinh trong Search Console.',
            'Xác minh website trên Bing Webmaster Tools (bing.com/webmasters, có thể nhập từ Google Search Console) và xem báo cáo AI Performance. Trong Google Search Console: kiểm tra website không tắt mục hiển thị trong tính năng AI tạo sinh, và xem báo cáo hiệu suất Generative AI.',
            items: $items);
    }

    private function rawHtml(HtmlDoc $doc): array
    {
        $t = config('seocheck.thresholds');
        // Chỉ đếm nội dung chính: menu, header, footer, cột bên dài cũng không làm trang "đạt"
        $length = mb_strlen($doc->mainText());
        $detail = 'Nội dung chính trong HTML gốc (chưa chạy JavaScript, không tính menu và chân trang) có khoảng '.number_format($length, 0, ',', '.').' ký tự chữ.';
        $fix = 'Nhiều bot AI (ChatGPT, Claude, Perplexity) không chạy JavaScript. Hãy để nội dung chính có sẵn trong HTML: dùng render phía máy chủ (SSR) hoặc tạo trang tĩnh (Next.js, Nuxt đều hỗ trợ), hoặc dùng dịch vụ prerender. Googlebot thì có chạy JavaScript.';

        if ($length >= $t['raw_html_pass_chars']) {
            return Check::make('raw_html', Check::PASS, 'Nội dung có sẵn trong HTML', $detail.' Bot không chạy JavaScript vẫn đọc được.');
        }
        if ($length >= $t['raw_html_warn_chars'] && ! $doc->looksLikeJsShell()) {
            return Check::make('raw_html', Check::WARN, 'HTML gốc có ít chữ', $detail.' Có thể trang chủ chủ yếu là hình ảnh, hoặc một phần nội dung chỉ hiện khi chạy JavaScript.', $fix);
        }

        // Tiêu chí theo nghiên cứu (không phải tài liệu chính thức) nên nặng nhất là "nên sửa"
        return Check::make('raw_html', Check::WARN, 'Nội dung chỉ hiện khi chạy JavaScript', $detail.($doc->looksLikeJsShell() ? ' Trang có dạng khung rỗng của ứng dụng JavaScript (React/Vue/Next…).' : '').' ChatGPT, Claude, Perplexity có thể thấy một trang gần như trắng.', $fix);
    }

    private function title(HtmlDoc $doc): array
    {
        $title = $doc->title();
        if ($title === null) {
            return Check::make('title', Check::FAIL, 'Thiếu thẻ tiêu đề (title)', 'Trang chủ không có thẻ <title>.', 'Đặt tiêu đề gồm tên thương hiệu và lĩnh vực chính, khoảng 30–60 ký tự.');
        }
        $length = mb_strlen($title);
        [$min, $max] = config('seocheck.thresholds.site_title');
        if ($length < $min || $length > $max) {
            return Check::make('title', Check::WARN, 'Tiêu đề '.($length < $min ? 'quá ngắn' : 'quá dài'), "\"{$title}\" ({$length} ký tự).", 'Google không giới hạn độ dài title, nhưng title quá dài bị cắt khi hiển thị, quá ngắn thì không nói rõ bạn làm gì. Nên có tên thương hiệu và lĩnh vực chính.');
        }

        return Check::make('title', Check::PASS, 'Có tiêu đề phù hợp', "\"{$title}\" ({$length} ký tự).");
    }

    private function metaDescription(HtmlDoc $doc): array
    {
        $description = $doc->metaDescription();
        if ($description === null) {
            return Check::make('meta_description', Check::WARN, 'Thiếu mô tả (meta description)', 'Google và AI sẽ tự trích một đoạn bất kỳ trên trang.', 'Viết 1–2 câu (khoảng 120–160 ký tự) nói rõ doanh nghiệp làm gì, cho ai, ở đâu.');
        }
        $length = mb_strlen($description);
        [$min, $max] = config('seocheck.thresholds.meta_description');

        return $length < $min || $length > $max
            ? Check::make('meta_description', Check::WARN, 'Mô tả '.($length < $min ? 'quá ngắn' : 'quá dài'), "\"{$description}\" ({$length} ký tự).", 'Google không giới hạn độ dài mô tả, nhưng phần quá dài bị cắt khi hiển thị. Khoảng 120–160 ký tự thường hiện trọn.')
            : Check::make('meta_description', Check::PASS, 'Có mô tả phù hợp', "\"{$description}\" ({$length} ký tự).");
    }

    private function h1(HtmlDoc $doc): array
    {
        $h1 = $doc->headings('h1');

        return match (true) {
            $h1 === [] => Check::make('h1', Check::WARN, 'Trang chủ không có thẻ H1', 'Thẻ H1 giúp máy hiểu chủ đề chính của trang.', 'Thêm một tiêu đề H1 nói rõ doanh nghiệp làm gì (không chỉ là logo).'),
            count($h1) > 1 => Check::make('h1', Check::WARN, 'Có '.count($h1).' thẻ H1', 'Các H1: "'.implode('", "', array_slice($h1, 0, 4)).'".', 'Mỗi trang nên có đúng một H1; các tiêu đề còn lại dùng H2, H3.'),
            default => Check::make('h1', Check::PASS, 'Có một thẻ H1', '"'.$h1[0].'".'),
        };
    }

    private function organizationSchema(HtmlDoc $doc): array
    {
        $orgTypes = ['Organization', 'Corporation', 'LocalBusiness', 'Store', 'OnlineStore', 'OnlineBusiness', 'ProfessionalService', 'Restaurant', 'FoodEstablishment', 'MedicalBusiness', 'MedicalOrganization', 'Dentist', 'EducationalOrganization', 'NGO', 'HomeAndConstructionBusiness', 'AutomotiveBusiness', 'LegalService', 'FinancialService', 'HealthAndBeautyBusiness', 'LodgingBusiness', 'Hotel', 'TravelAgency', 'RealEstateAgent'];
        $found = null;
        foreach ($doc->jsonLd() as $item) {
            $types = array_filter((array) $item['@type'], 'is_string');
            if (array_intersect($types, $orgTypes) !== []) {
                $found = $item;
                break;
            }
        }

        $fix = 'Thêm schema Organization (hoặc LocalBusiness nếu có cửa hàng/văn phòng) ở trang chủ: tên, logo, địa chỉ, số điện thoại và "sameAs" trỏ tới Facebook, YouTube, LinkedIn… Đây là cách giúp Google nhận diện thương hiệu như một thực thể. Plugin Rank Math/Yoast có sẵn mục này.';
        $code = <<<'JSON'
<script type="application/ld+json">
{
  "@context": "https://schema.org",
  "@type": "Organization",
  "name": "Tên công ty",
  "url": "https://tenmien.vn/",
  "logo": "https://tenmien.vn/logo.png",
  "telephone": "+84-28-0000-0000",
  "sameAs": ["https://www.facebook.com/...", "https://www.youtube.com/@..."]
}
</script>
JSON;

        if ($found === null) {
            return Check::make('organization_schema', Check::WARN, 'Chưa có schema Organization/LocalBusiness', 'Không tìm thấy dữ liệu có cấu trúc mô tả doanh nghiệp.', $fix, $code);
        }

        $type = implode(', ', array_filter((array) $found['@type'], 'is_string'));
        $name = is_string($found['name'] ?? null) ? $found['name'] : null;
        $sameAs = array_filter((array) ($found['sameAs'] ?? []), 'is_string');
        $detail = "Có schema {$type}".($name ? " cho \"{$name}\"" : '').'.';

        return $sameAs === []
            ? Check::make('organization_schema', Check::WARN, 'Schema doanh nghiệp thiếu "sameAs"', $detail.' Chưa khai báo các trang mạng xã hội chính thức.', 'Thêm "sameAs" liệt kê link Facebook, YouTube, LinkedIn, Zalo OA… để Google nối các tài khoản này với thương hiệu.', $code)
            : Check::make('organization_schema', Check::PASS, 'Có schema doanh nghiệp', $detail.' Có '.count($sameAs).' link mạng xã hội trong "sameAs".');
    }

    private function trustPages(HtmlDoc $doc, string $origin): array
    {
        $host = parse_url($origin, PHP_URL_HOST);
        $patterns = [
            'Giới thiệu' => '~(gioi-?thieu|ve-chung-toi|about|introduce|cong-ty)~i',
            'Liên hệ' => '~(lien-?he|contact)~i',
            'Chính sách' => '~(chinh-?sach|privacy|bao-mat|dieu-khoan|terms|policy)~i',
        ];
        $textPatterns = [
            'Giới thiệu' => '~(giới thiệu|về chúng tôi|about)~iu',
            'Liên hệ' => '~(liên hệ|contact)~iu',
            'Chính sách' => '~(chính sách|bảo mật|điều khoản|privacy|terms)~iu',
        ];

        $found = array_fill_keys(array_keys($patterns), false);
        foreach ($doc->links() as $link) {
            if (parse_url($link['href'], PHP_URL_HOST) !== $host) {
                continue;
            }
            $path = (string) parse_url($link['href'], PHP_URL_PATH);
            foreach ($patterns as $label => $pattern) {
                if (preg_match($pattern, $path) || preg_match($textPatterns[$label], $link['text'])) {
                    $found[$label] = true;
                }
            }
        }

        $items = [];
        foreach ($found as $label => $ok) {
            $items[] = ['label' => "Trang {$label}", 'status' => $ok ? Check::PASS : Check::WARN, 'note' => $ok ? 'Có link từ trang chủ' : 'Không thấy link từ trang chủ'];
        }
        $missing = array_keys(array_filter($found, fn ($ok) => ! $ok));
        $fix = 'Google và AI đánh giá độ tin cậy (E-E-A-T) qua thông tin rõ ràng về doanh nghiệp: ai đứng sau website, liên hệ thế nào. Thêm các trang còn thiếu và đặt link ở menu hoặc chân trang.';

        return match (count($missing)) {
            0 => Check::make('trust_pages', Check::PASS, 'Có đủ trang Giới thiệu, Liên hệ, Chính sách', 'Đều có link từ trang chủ.', items: $items),
            3 => Check::make('trust_pages', Check::WARN, 'Không thấy trang Giới thiệu, Liên hệ, Chính sách', 'Trang chủ không có link tới các trang này.', $fix, items: $items),
            default => Check::make('trust_pages', Check::WARN, 'Thiếu trang '.implode(', ', $missing), 'Không thấy link tới trang '.implode(', ', $missing).' từ trang chủ.', $fix, items: $items),
        };
    }

    // ---------------------------------------------------------------- Bước 2: robots.txt

    private function robots(string $origin, string $path = '/'): array
    {
        $res = $this->fetcher->fetch($origin.'robots.txt', ['accept' => 'text/plain,*/*;q=0.5', 'max_bytes' => 512 * 1024]);
        $checks = [];
        $content = '';

        if ($res->status >= 500 || $res->status === 429 || $res->status === 0) {
            $checks[] = Check::make('robots_file', Check::FAIL, 'robots.txt bị lỗi', match (true) {
                $res->status === 429 => 'robots.txt trả về mã 429 (quá nhiều yêu cầu), thường do tường lửa hoặc giới hạn tần suất.',
                $res->status > 0 => "robots.txt trả về lỗi máy chủ {$res->status}.",
                default => (string) $res->error,
            }, 'Theo tài liệu của Google, khi robots.txt trả lỗi máy chủ (5xx) hoặc 429, Google tạm dừng thu thập cả website (khoảng 12 giờ mỗi lần) cho tới khi đọc được file. Kiểm tra máy chủ và tường lửa để robots.txt luôn trả về mã 200 (hoặc 404 nếu không dùng).');
        } elseif ($res->status === 404 || $res->status === 410 || ! $res->ok() || ! self::looksLikeRobots($res)) {
            // Theo Google, thiếu robots.txt (4xx trừ 429) nghĩa là không giới hạn gì: không phải lỗi
            $checks[] = Check::make('robots_file', Check::INFO, 'Chưa có robots.txt', 'Không có file robots.txt: theo Google, mọi bot được phép vào. Không phải lỗi, nhưng nên có để khai báo sitemap.',
                'Tạo file robots.txt ở thư mục gốc website, cho phép bot tìm kiếm và khai báo sitemap.', "User-agent: *\nAllow: /\n\nSitemap: {$origin}sitemap.xml");
        } else {
            $content = $res->body;
            $checks[] = Check::make('robots_file', Check::PASS, 'Có robots.txt', 'Đọc được '.$origin.'robots.txt.');
        }

        $robots = new RobotsTxt($content);
        $bots = config('seocheck.bots');

        $searchItems = [];
        $blockedSearch = [];
        $blockedUser = [];
        $trainingItems = [];
        foreach ($bots as $name => $bot) {
            $allowed = $robots->isAllowed($name, $path);
            $note = $bot['vendor'].($robots->hasGroupFor($name) ? ' · có khai báo riêng' : '');
            if ($bot['group'] === 'training') {
                $trainingItems[] = ['label' => $name, 'status' => $allowed ? Check::PASS : Check::INFO, 'note' => $note.($allowed ? '' : ' · đang chặn')];

                continue;
            }
            $searchItems[] = ['label' => $name, 'status' => $allowed ? Check::PASS : ($bot['group'] === 'search' ? Check::FAIL : Check::WARN), 'note' => $note];
            if (! $allowed) {
                $bot['group'] === 'search' ? $blockedSearch[] = $name : $blockedUser[] = $name;
            }
        }

        $code = "User-agent: OAI-SearchBot\nUser-agent: ChatGPT-User\nUser-agent: Claude-SearchBot\nUser-agent: Claude-User\nUser-agent: PerplexityBot\nUser-agent: Perplexity-User\nUser-agent: Applebot\nUser-agent: DuckAssistBot\nUser-agent: Bingbot\nUser-agent: Googlebot\nAllow: /";
        $fix = 'Bot tìm kiếm và bot đọc trang của AI cần được phép vào thì website mới được trích dẫn. Thêm nhóm cho phép dưới đây vào robots.txt (đặt trước các luật chặn), hoặc gỡ luật đang chặn các bot này.';

        if ($blockedSearch !== []) {
            $checks[] = Check::make('robots_search_bots', Check::FAIL, 'robots.txt đang chặn bot tìm kiếm', 'Đang chặn: '.implode(', ', $blockedSearch).($path !== '/' ? " (với đường dẫn {$path})" : '').'. Các công cụ này sẽ không đọc và không trích dẫn được '.($path !== '/' ? 'trang này' : 'website').'.', $fix, $code, $searchItems);
        } elseif ($blockedUser !== []) {
            $checks[] = Check::make('robots_search_bots', Check::WARN, 'robots.txt đang chặn bot đọc trang của AI', 'Đang chặn: '.implode(', ', $blockedUser).'. Khi người dùng gửi link hoặc hỏi về website, AI không mở được trang.', $fix, $code, $searchItems);
        } else {
            $checks[] = Check::make('robots_search_bots', Check::PASS, 'robots.txt cho phép bot tìm kiếm và bot AI', 'Googlebot, Bingbot và bot tìm kiếm của ChatGPT, Claude, Perplexity đều được phép vào.', items: $searchItems);
        }

        $blockedTraining = array_column(array_filter($trainingItems, fn ($i) => $i['status'] === Check::INFO), 'label');
        $checks[] = Check::make('robots_training_bots', Check::INFO, 'Bot lấy dữ liệu huấn luyện AI',
            ($blockedTraining === [] ? 'Không chặn bot huấn luyện nào.' : 'Đang chặn: '.implode(', ', $blockedTraining).'.')
            .' Chặn hay cho phép nhóm này (GPTBot, ClaudeBot, Google-Extended) là lựa chọn của bạn: không ảnh hưởng việc được trích dẫn trong câu trả lời của AI.',
            items: $trainingItems);

        return ['checks' => $checks, 'meta' => ['sitemaps' => array_slice($robots->sitemaps(), 0, 10)]];
    }

    private static function looksLikeRobots(FetchResult $res): bool
    {
        $type = strtolower((string) $res->header('content-type'));
        if (str_contains($type, 'html') && preg_match('~<html|<body~i', $res->body)) {
            return false; // trang 404 "mềm" trả về HTML
        }

        return true;
    }

    // ---------------------------------------------------------------- Bước 3: sitemap

    /** @param  list<string>  $declared */
    private function sitemap(string $origin, array $declared): array
    {
        $candidates = $declared !== [] ? $declared : [$origin.'sitemap.xml', $origin.'sitemap_index.xml', $origin.'wp-sitemap.xml'];
        $found = null;
        $xml = null;

        foreach (array_slice($candidates, 0, 4) as $url) {
            try {
                $res = $this->fetcher->fetch($url, ['accept' => 'application/xml,text/xml;q=0.9,*/*;q=0.5', 'max_bytes' => 5 * 1024 * 1024]);
            } catch (UnsafeUrlException) {
                continue;
            }
            $parsed = $res->ok() ? self::parseXml($res->body) : null;
            if ($parsed !== null) {
                $found = $res->url;
                $xml = $parsed;
                break;
            }
        }

        $fixMissing = 'Tạo sitemap.xml (WordPress có sẵn ở /wp-sitemap.xml, hoặc dùng Rank Math/Yoast) và khai báo trong robots.txt bằng dòng "Sitemap: …". Sitemap giúp Google, Bing và bot AI tìm bài mới nhanh hơn.';
        $checks = [];
        if ($found === null) {
            // Google: website nhỏ, liên kết tốt có thể không cần sitemap, nên chỉ là "nên sửa"
            $checks[] = Check::make('sitemap', Check::WARN, 'Không tìm thấy sitemap', $declared === [] ? 'Không có sitemap khai báo trong robots.txt, và không có ở các địa chỉ thường gặp.' : 'Sitemap khai báo trong robots.txt không đọc được.', $fixMissing);
            $checks[] = $this->indexNowInfo();

            return ['checks' => $checks, 'meta' => []];
        }

        [$urlCount, $lastmod, $childCount, $sameLastmod] = $this->sitemapStats($xml);
        $detail = ($childCount !== null ? "Sitemap tổng ({$childCount} sitemap con)" : 'Sitemap').' tại '.$found.'.';
        if ($urlCount !== null) {
            $detail .= ' '.($childCount !== null ? 'Sitemap con mới nhất có ' : 'Có ').number_format($urlCount, 0, ',', '.').' link.';
        }
        if ($lastmod) {
            $detail .= ' Ngày cập nhật (lastmod) gần nhất: '.$lastmod->format('d/m/Y').'.';
        }
        if ($declared === []) {
            $detail .= ' Chưa khai báo trong robots.txt (không bắt buộc nếu đã gửi sitemap trong Search Console và Bing Webmaster Tools).';
        }

        // Google chỉ dùng lastmod khi nó chính xác; mọi link cùng một lastmod thường là sitemap tự đóng dấu giờ tạo file
        $checks[] = $sameLastmod
            ? Check::make('sitemap', Check::WARN, 'lastmod trong sitemap không đáng tin', $detail.' Mọi link có cùng một ngày giờ cập nhật, nên Google sẽ bỏ qua thông tin này.', 'Để lastmod là ngày nội dung trang thật sự thay đổi (plugin SEO như Rank Math, Yoast làm đúng việc này), không phải ngày tạo file sitemap.', $declared === [] ? 'Sitemap: '.$found : null)
            : Check::make('sitemap', Check::PASS, 'Có sitemap', $detail, $declared === [] ? 'Có thể thêm dòng dưới đây vào robots.txt để mọi công cụ tìm kiếm đều thấy sitemap.' : null, $declared === [] ? 'Sitemap: '.$found : null);
        $checks[] = $this->indexNowInfo();

        return ['checks' => $checks, 'meta' => ['sitemap_url' => $found]];
    }

    /** @return array{0: int|null, 1: Carbon|null, 2: int|null} */
    private function sitemapStats(\SimpleXMLElement $xml): array
    {
        $root = $xml->getName();
        if ($root === 'sitemapindex') {
            $children = [];
            foreach ($xml->sitemap as $node) {
                $children[] = ['loc' => trim((string) $node->loc), 'lastmod' => self::date((string) $node->lastmod)];
            }
            usort($children, fn ($a, $b) => ($b['lastmod']?->timestamp ?? 0) <=> ($a['lastmod']?->timestamp ?? 0));
            $latest = $children[0]['lastmod'] ?? null;
            $count = null;
            $same = false;
            if (! empty($children[0]['loc'])) {
                try {
                    $res = $this->fetcher->fetch($children[0]['loc'], ['accept' => 'application/xml,text/xml;q=0.9,*/*;q=0.5', 'max_bytes' => 5 * 1024 * 1024]);
                    $child = $res->ok() ? self::parseXml($res->body) : null;
                    if ($child !== null && $child->getName() === 'urlset') {
                        [$count, $childLatest, , $same] = $this->sitemapStats($child);
                        $latest = $childLatest && (! $latest || $childLatest->gt($latest)) ? $childLatest : $latest;
                    }
                } catch (UnsafeUrlException) {
                    // bỏ qua sitemap con trỏ ra ngoài
                }
            }

            return [$count, $latest, count($children), $same];
        }

        $count = 0;
        $latest = null;
        $raw = [];
        foreach ($xml->url as $node) {
            $count++;
            $raw[] = trim((string) $node->lastmod);
            $date = self::date((string) $node->lastmod);
            if ($date && (! $latest || $date->gt($latest))) {
                $latest = $date;
            }
        }

        $withDate = array_filter($raw, fn ($v) => $v !== '');
        $same = $count >= config('seocheck.thresholds.lastmod_same_min_urls')
            && count($withDate) === $count && count(array_unique($withDate)) === 1;

        return [$count, $latest, null, $same];
    }

    private function indexNowInfo(): array
    {
        return Check::make('indexnow', Check::INFO, 'IndexNow: báo bài mới cho Bing ngay lập tức',
            'Không kiểm tra tự động được website đã bật IndexNow chưa. IndexNow báo cho Bing (và Yandex, Naver…) mỗi khi bạn đăng hoặc sửa bài; ChatGPT và Copilot dựa nhiều vào dữ liệu của Bing nên bài mới đến được các AI này sớm hơn. Google không dùng IndexNow.',
            'WordPress: bật IndexNow trong Rank Math (Instant Indexing) hoặc Yoast, hoặc cài plugin IndexNow của Microsoft. Sau đó đăng ký website trong Bing Webmaster Tools để xem báo cáo AI Performance.');
    }

    private static function parseXml(string $body): ?\SimpleXMLElement
    {
        if (str_starts_with($body, "\x1f\x8b")) {
            $body = (string) @gzdecode($body);
        }
        if (! preg_match('~<(urlset|sitemapindex)[\s>]~', $body)) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            return null;
        }

        return in_array($xml->getName(), ['urlset', 'sitemapindex'], true) ? $xml : null;
    }

    private static function date(string $value): ?Carbon
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        try {
            $date = Carbon::parse($value);

            return $date->isFuture() ? now() : $date;
        } catch (\Throwable) {
            return null;
        }
    }

    // ---------------------------------------------------------------- Bước 4: thử truy cập bằng bot AI

    private function bots(SeoCheck $check, array $meta): array
    {
        $origin = $meta['origin'] ?? self::origin($check->url);
        $baseline = Cache::get(self::cacheKey($check));
        if (! is_array($baseline) || ! ($baseline['status'] ?? 0)) {
            $res = $this->fetcher->fetch($origin, ['user_agent' => config('seocheck.fetch.browser_user_agent'), 'max_bytes' => 512 * 1024]);
            $baseline = ['status' => $res->status, 'length' => strlen($res->body), 'challenge' => self::looksLikeChallenge($res->body)];
        }

        $disclaimer = 'Kết quả đo từ máy chủ kiểm tra, không phải từ IP thật của các bot, nên chỉ mang tính tham khảo: tường lửa có thể chặn theo IP (khi đó bot thật vẫn vào được) hoặc chỉ chặn IP của bot (khi đó công cụ không phát hiện được).';

        if ($baseline['status'] < 200 || $baseline['status'] >= 400 || $baseline['challenge']) {
            return ['checks' => [Check::make('bot_access', Check::INFO, 'Không so sánh được với trình duyệt',
                'Website trả lỗi hoặc trang thử thách ngay cả khi truy cập như trình duyệt từ máy chủ kiểm tra, nên không xác định được có chặn riêng bot AI hay không. '.$disclaimer)], 'meta' => []];
        }

        $items = [];
        $blockedSearch = [];
        $blockedUser = [];
        foreach (config('seocheck.bots') as $name => $bot) {
            if (! ($bot['probe'] ?? false) || ! $bot['ua']) {
                continue;
            }
            $res = $this->fetcher->fetch($origin, ['user_agent' => $bot['ua'], 'timeout' => 8, 'max_bytes' => 512 * 1024]);
            $reason = $this->blockReason($res, $baseline);
            $items[] = ['label' => $name, 'status' => $reason === null ? Check::PASS : ($bot['group'] === 'search' ? Check::FAIL : Check::WARN), 'note' => $reason ?? ('HTTP '.$res->status)];
            if ($reason !== null) {
                $bot['group'] === 'search' ? $blockedSearch[] = $name : $blockedUser[] = $name;
            }
        }

        $fix = 'Kiểm tra tường lửa và plugin bảo mật (Cloudflare → Security → Bots / WAF, Wordfence, iThemes…): cho phép các bot tìm kiếm của AI, hoặc tắt chế độ "chặn bot AI". Với Cloudflare, mục "Block AI bots" chặn cả bot tìm kiếm của ChatGPT, Claude, Perplexity.';

        $check = match (true) {
            $blockedSearch !== [] => Check::make('bot_access', Check::FAIL, 'Có thể tường lửa đang chặn bot AI', 'Website phản hồi khác thường với: '.implode(', ', $blockedSearch).'. '.$disclaimer, $fix, items: $items),
            $blockedUser !== [] => Check::make('bot_access', Check::WARN, 'Có thể tường lửa đang chặn bot đọc trang của AI', 'Website phản hồi khác thường với: '.implode(', ', $blockedUser).'. '.$disclaimer, $fix, items: $items),
            default => Check::make('bot_access', Check::PASS, 'Bot AI truy cập được website', 'Các bot đều nhận được trang giống như trình duyệt. '.$disclaimer, items: $items),
        };

        return ['checks' => [$check], 'meta' => []];
    }

    /** @param  array{status: int, length: int, challenge: bool}  $baseline */
    private function blockReason(FetchResult $res, array $baseline): ?string
    {
        if ($res->status === 0) {
            return 'Không phản hồi ('.$res->error.')';
        }
        if (in_array($res->status, [401, 403, 406, 429, 451, 503], true) || $res->status >= 500) {
            return "Bị từ chối (HTTP {$res->status})";
        }
        if (self::looksLikeChallenge($res->body)) {
            return 'Nhận trang thử thách/captcha';
        }
        if ($baseline['length'] > 5000 && strlen($res->body) < $baseline['length'] * 0.2) {
            return 'Nội dung trả về ít hơn hẳn so với trình duyệt';
        }

        return null;
    }

    private static function looksLikeChallenge(string $body): bool
    {
        $head = strtolower(substr($body, 0, 20000));
        if (strlen($body) > 60000) {
            return false; // trang thử thách luôn ngắn; trang thật dài không xét
        }
        foreach (self::CHALLENGE_MARKERS as $marker) {
            if (str_contains($head, $marker)) {
                return true;
            }
        }

        return false;
    }

    private static function cacheKey(SeoCheck $check): string
    {
        return "seocheck:{$check->uuid}:baseline";
    }
}
