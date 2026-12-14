<?php

namespace App\Modules\SeoCheck\Support;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Kiểm tra một bài viết hoặc một trang nội dung (không dùng AI): những gì Google và AI dựa vào để hiểu, tin và trích dẫn bài.
 */
class ArticleAudit
{
    /** Mở đầu thường gặp của tiêu đề dạng câu hỏi trong tiếng Việt */
    private const QUESTION_STARTS = ['làm sao', 'làm thế nào', 'cách ', 'tại sao', 'vì sao', 'có nên', 'nên ', 'bao nhiêu', 'bao lâu', 'khi nào', 'ở đâu', 'what', 'how', 'why', 'when', 'which', 'can ', 'should'];

    private const QUESTION_PARTS = ['?', ' là gì', ' như thế nào', ' thế nào', ' bao nhiêu', ' bao lâu', ' có tốt không', ' có nên', ' khác nhau', ' so với', ' ra sao'];

    public function __construct(private SafeFetcher $fetcher) {}

    /**
     * @return array{checks: list<array<string, mixed>>, title: ?string, url: string}
     */
    public function audit(string $url): array
    {
        $res = $this->fetcher->fetch($url, ['user_agent' => config('seocheck.fetch.browser_user_agent')]);
        if (! $res->ok() || ! $res->isHtml()) {
            return ['url' => $url, 'title' => null, 'checks' => [Check::make('page_status', Check::FAIL, 'Không tải được trang',
                $res->status === 0 ? (string) $res->error : ($res->ok() ? 'Link này không phải trang HTML.' : "Trang trả về mã lỗi HTTP {$res->status}."),
                'Kiểm tra link có đúng không và trang có đang hoạt động không.')]];
        }

        $doc = new HtmlDoc($res->body, $res->url);
        $checks = [];

        $robots = trim(($doc->metaRobots() ?? '').', '.($res->header('x-robots-tag') ?? ''), ', ');
        $checks[] = str_contains($robots, 'noindex')
            ? Check::make('noindex', Check::FAIL, 'Trang đang chặn lập chỉ mục (noindex)', "Thẻ robots: \"{$robots}\". Google và AI search sẽ không đưa trang này vào kết quả.", 'Gỡ "noindex" nếu bạn muốn bài này lên Google. Với Rank Math/Yoast: mở bài → tab SEO nâng cao → chọn "Index".')
            : Check::make('noindex', Check::PASS, 'Trang cho phép lập chỉ mục', 'Không có thẻ noindex.');

        $checks[] = $this->canonical($doc, $res->url);
        $checks[] = $this->title($doc);
        $checks[] = $this->metaDescription($doc);
        $checks[] = $this->h1($doc);
        $checks[] = $this->wordCount($doc);
        $checks[] = $this->headings($doc);
        $checks[] = $this->structure($doc);
        $checks[] = $this->author($doc);
        $checks[] = $this->freshness($doc);
        $checks[] = $this->images($doc);
        $checks[] = $this->internalLinks($doc);
        $checks[] = $this->schema($doc);

        if ($doc->wordCount() < 150 && $doc->looksLikeJsShell()) {
            $checks[] = Check::make('raw_html', Check::WARN, 'Nội dung chỉ hiện khi chạy JavaScript', 'HTML gốc gần như không có chữ. Nhiều bot AI không chạy JavaScript nên sẽ thấy trang trắng.', 'Dùng render phía máy chủ (SSR) hoặc trang tĩnh để nội dung có sẵn trong HTML.');
        }

        return ['url' => $res->url, 'title' => $doc->title(), 'checks' => $checks];
    }

    private function canonical(HtmlDoc $doc, string $url): array
    {
        $canonical = $doc->canonical();
        if ($canonical === null) {
            return Check::make('canonical', Check::WARN, 'Thiếu thẻ canonical', 'Không có <link rel="canonical">. Khi cùng nội dung có nhiều link (có tham số, có/không dấu /), Google phải tự đoán link chính.', 'Thêm thẻ canonical trỏ về chính link của bài. Rank Math/Yoast tự thêm thẻ này.');
        }
        $norm = fn (string $u) => rtrim(strtolower(preg_replace('~^https?://(www\.)?~i', '', strtok($u, '?#'))), '/');
        if ($norm($canonical) !== $norm($url)) {
            return Check::make('canonical', Check::WARN, 'Canonical trỏ sang trang khác', "Canonical là {$canonical}. Google sẽ ưu tiên link đó thay cho trang này.", 'Nếu đây là bài gốc, sửa canonical trỏ về chính link của bài.');
        }

        return Check::make('canonical', Check::PASS, 'Canonical đúng', 'Thẻ canonical trỏ về chính trang này.');
    }

    private function title(HtmlDoc $doc): array
    {
        $title = $doc->title();
        if ($title === null) {
            return Check::make('title', Check::FAIL, 'Thiếu thẻ tiêu đề (title)', 'Trang không có thẻ <title>.', 'Đặt tiêu đề nói rõ bài trả lời câu hỏi gì, khoảng 30–65 ký tự.');
        }
        $length = mb_strlen($title);
        [$min, $max] = config('seocheck.thresholds.article_title');

        return $length < $min || $length > $max
            ? Check::make('title', Check::WARN, 'Tiêu đề '.($length < $min ? 'quá ngắn' : 'quá dài'), "\"{$title}\" ({$length} ký tự).", 'Google không giới hạn độ dài title, nhưng title quá dài bị cắt khi hiển thị. Nên chứa đúng điều người đọc đang tìm (ví dụ: "Máy lọc nước RO hay Nano: chọn loại nào cho nước máy Hà Nội?").')
            : Check::make('title', Check::PASS, 'Tiêu đề phù hợp', "\"{$title}\" ({$length} ký tự).");
    }

    private function metaDescription(HtmlDoc $doc): array
    {
        $description = $doc->metaDescription();
        if ($description === null) {
            return Check::make('meta_description', Check::WARN, 'Thiếu mô tả (meta description)', 'Google và AI sẽ tự trích một đoạn bất kỳ.', 'Viết 1–2 câu tóm tắt câu trả lời chính của bài (khoảng 120–160 ký tự).');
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
            $h1 === [] => Check::make('h1', Check::WARN, 'Không có thẻ H1', 'Tiêu đề bài nên nằm trong thẻ H1.', 'Đặt tiêu đề bài trong thẻ H1 (đa số theme blog làm sẵn).'),
            count($h1) > 1 => Check::make('h1', Check::WARN, 'Có '.count($h1).' thẻ H1', 'Các H1: "'.implode('", "', array_slice($h1, 0, 4)).'".', 'Mỗi trang nên có đúng một H1; các tiêu đề con dùng H2, H3.'),
            default => Check::make('h1', Check::PASS, 'Có một thẻ H1', '"'.$h1[0].'".'),
        };
    }

    /** Độ dài bài chỉ để thông tin: Google nhiều lần nói số chữ không phải yếu tố xếp hạng. */
    private function wordCount(HtmlDoc $doc): array
    {
        $words = $doc->wordCount();
        $short = config('seocheck.thresholds.short_article_words');
        $detail = 'Nội dung chính khoảng '.number_format($words, 0, ',', '.').' chữ. Google không dùng số chữ để xếp hạng; viết dài hay ngắn tuỳ người đọc cần.';

        return $words < $short
            ? Check::make('word_count', Check::INFO, 'Bài khá ngắn', $detail, 'Kiểm tra xem bài đã trả lời trọn câu hỏi chưa: có đủ chi tiết, ví dụ, số liệu cần thiết không. Đừng thêm chữ chỉ để đủ độ dài.')
            : Check::make('word_count', Check::INFO, 'Độ dài bài', $detail);
    }

    public static function isQuestion(string $heading): bool
    {
        $h = ' '.mb_strtolower(trim($heading)).' ';
        foreach (self::QUESTION_STARTS as $start) {
            if (str_starts_with(ltrim($h), $start)) {
                return true;
            }
        }
        foreach (self::QUESTION_PARTS as $part) {
            if (str_contains($h, $part)) {
                return true;
            }
        }

        return false;
    }

    private function headings(HtmlDoc $doc): array
    {
        $subs = array_merge($doc->headings('h2'), $doc->headings('h3'));
        if ($subs === []) {
            return Check::make('headings', Check::WARN, 'Bài không có tiêu đề phụ (H2/H3)', 'Bài là một khối chữ liền, khó đọc lướt và khó cho AI tách từng đoạn để trích.', 'Chia bài thành các phần bằng H2, mỗi H2 là một câu hỏi người đọc hay hỏi, và câu đầu tiên của phần đó trả lời thẳng câu hỏi.');
        }
        $questions = array_values(array_filter($subs, [self::class, 'isQuestion']));
        $detail = count($subs).' tiêu đề phụ, '.count($questions).' tiêu đề dạng câu hỏi.';
        if (count($questions) === 0) {
            return Check::make('headings', Check::WARN, 'Tiêu đề phụ chưa có dạng câu hỏi', $detail.' Ví dụ hiện có: "'.implode('", "', array_slice($subs, 0, 3)).'".', 'AI search tách câu hỏi của người dùng thành nhiều câu nhỏ rồi tìm đoạn trả lời. Đặt một số H2 đúng như câu khách hỏi (ví dụ "Máy lọc RO bao lâu phải thay lõi?") và trả lời ngay câu đầu.');
        }

        return Check::make('headings', Check::PASS, 'Có tiêu đề phụ dạng câu hỏi', $detail.' Ví dụ: "'.$questions[0].'".');
    }

    private function structure(HtmlDoc $doc): array
    {
        $s = $doc->structureCounts();
        if ($s['tables'] + $s['lists'] === 0) {
            return Check::make('structure', Check::INFO, 'Chưa có bảng hoặc danh sách', 'AI hay lấy nguyên bảng so sánh và danh sách các bước để trả lời.', 'Nếu bài có so sánh (giá, thông số, ưu nhược điểm) hoặc các bước làm, trình bày bằng bảng hoặc danh sách.');
        }

        return Check::make('structure', Check::PASS, 'Có bảng hoặc danh sách', "{$s['tables']} bảng, {$s['lists']} danh sách.");
    }

    private function author(HtmlDoc $doc): array
    {
        $author = $doc->author();

        return $author === null
            ? Check::make('author', Check::WARN, 'Không thấy tên tác giả', 'Google đánh giá độ tin cậy (E-E-A-T) qua việc ai viết bài và người đó có chuyên môn không.', 'Hiện tên tác giả trên bài (kèm trang giới thiệu tác giả nếu có) và khai báo "author" trong schema Article.')
            : Check::make('author', Check::PASS, 'Có tác giả', "Tác giả: {$author}.");
    }

    private function freshness(HtmlDoc $doc): array
    {
        $dates = $doc->dates();
        $parse = function (?string $v): ?Carbon {
            try {
                return $v ? Carbon::parse($v) : null;
            } catch (Throwable) {
                return null;
            }
        };
        $published = $parse($dates['published']);
        $modified = $parse($dates['modified']);
        $latest = $modified && (! $published || $modified->gt($published)) ? $modified : $published;

        if ($latest === null) {
            return Check::make('freshness', Check::WARN, 'Không thấy ngày đăng hoặc ngày cập nhật', 'Người đọc và AI không biết thông tin còn mới không.', 'Hiện ngày đăng và ngày cập nhật trên bài, và khai báo datePublished, dateModified trong schema Article.');
        }
        $detail = ($published ? 'Đăng ngày '.$published->format('d/m/Y').'. ' : '').($modified ? 'Cập nhật ngày '.$modified->format('d/m/Y').'.' : '');
        if ($latest->lt(now()->subMonths($months = config('seocheck.thresholds.freshness_months')))) {
            return Check::make('freshness', Check::WARN, "Bài hơn {$months} tháng chưa cập nhật", trim($detail), 'Rà lại số liệu, giá, quy định trong bài và cập nhật. Ghi rõ ngày cập nhật mới.');
        }

        return Check::make('freshness', Check::PASS, 'Bài còn mới', trim($detail));
    }

    private function images(HtmlDoc $doc): array
    {
        $img = $doc->images();
        if ($img['total'] === 0) {
            return Check::make('images_alt', Check::INFO, 'Bài không có ảnh', 'Ảnh thật (sản phẩm, quá trình làm, kết quả) giúp bài đáng tin hơn.');
        }

        return $img['missing_alt'] > 0
            ? Check::make('images_alt', Check::WARN, "{$img['missing_alt']}/{$img['total']} ảnh thiếu mô tả (alt)", 'Bot không nhìn được ảnh, chỉ đọc được phần alt.', 'Viết alt mô tả đúng nội dung ảnh (ví dụ: "Lõi lọc RO sau 6 tháng dùng nước giếng khoan"), không nhồi từ khoá.')
            : Check::make('images_alt', Check::PASS, 'Ảnh đều có mô tả (alt)', "{$img['total']} ảnh.");
    }

    private function internalLinks(HtmlDoc $doc): array
    {
        $links = $doc->mainLinks();

        return $links['internal'] < config('seocheck.thresholds.internal_links_min')
            ? Check::make('internal_links', Check::WARN, 'Ít link nội bộ', "Nội dung chính có {$links['internal']} link tới trang khác của website.", 'Dẫn sang 2–5 bài liên quan và trang sản phẩm/dịch vụ phù hợp. Link nội bộ giúp Google hiểu chủ đề và giúp bài mới được tìm thấy nhanh hơn.')
            : Check::make('internal_links', Check::PASS, 'Có link nội bộ', "{$links['internal']} link tới trang khác của website.");
    }

    private function schema(HtmlDoc $doc): array
    {
        $types = $doc->schemaTypes();
        $content = array_intersect($types, ['Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'Product', 'Service', 'Recipe', 'Event', 'Course', 'LocalBusiness', 'Organization', 'WebPage', 'CollectionPage', 'AboutPage', 'ContactPage']);

        return $content === []
            ? Check::make('article_schema', Check::WARN, 'Chưa có schema cho trang', $types === [] ? 'Không có dữ liệu có cấu trúc.' : 'Có: '.implode(', ', $types).'.', 'Với bài blog, thêm schema Article/BlogPosting (tiêu đề, tác giả, ngày đăng, ngày cập nhật). Rank Math/Yoast tự thêm khi bật. Schema không giúp được AI trích dẫn nhiều hơn, nhưng giúp Google hiểu đúng tác giả và ngày cập nhật.')
            : Check::make('article_schema', Check::PASS, 'Có schema cho trang', 'Có: '.implode(', ', $types).'.');
    }
}
