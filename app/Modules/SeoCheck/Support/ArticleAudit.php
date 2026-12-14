<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Kiểm tra một bài viết hoặc một trang nội dung (không dùng AI): những gì Google và AI dựa vào để hiểu, tin và trích dẫn bài.
 */
class ArticleAudit
{
    /** Mở đầu thường gặp của tiêu đề dạng câu hỏi trong tiếng Việt */
    private const QUESTION_STARTS = ['làm sao', 'làm thế nào', 'cách ', 'tại sao', 'vì sao', 'có nên', 'nên ', 'bao nhiêu', 'bao lâu', 'khi nào', 'ở đâu', 'what', 'how', 'why', 'when', 'which', 'can ', 'should'];

    private const QUESTION_PARTS = ['?', ' là gì', ' như thế nào', ' thế nào', ' bao nhiêu', ' bao lâu', ' có tốt không', ' có nên', ' khác nhau', ' so với', ' ra sao'];

    public function __construct(private SafeFetcher $fetcher, private PageChecks $page) {}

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
        if ($soft = PageChecks::softNotFound($doc, 'page_status')) {
            return ['url' => $res->url, 'title' => $doc->title(), 'checks' => [$soft]];
        }
        $checks = [];

        $robots = PageChecks::robotsDirectives($doc, $res);
        $checks[] = str_contains($robots, 'noindex')
            ? Check::make('noindex', Check::FAIL, 'Trang đang chặn lập chỉ mục (noindex)', "Thẻ robots: \"{$robots}\". Google và AI search sẽ không đưa trang này vào kết quả.", 'Gỡ "noindex" nếu bạn muốn bài này lên Google. Với Rank Math/Yoast: mở bài → tab SEO nâng cao → chọn "Index".')
            : Check::make('noindex', Check::PASS, 'Trang cho phép lập chỉ mục', 'Không có thẻ noindex.');

        $checks[] = PageChecks::snippet($doc, $res);
        $checks[] = PageChecks::redirects($res, $url);
        $checks[] = $this->page->canonical($doc, $res->url);
        $checks[] = PageChecks::viewport($doc);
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
        if ($consistency = PageChecks::schemaConsistency($doc)) {
            $checks[] = $consistency;
        }

        if ($doc->wordCount() < 150 && $doc->looksLikeJsShell()) {
            $checks[] = Check::make('raw_html', Check::WARN, 'Nội dung chỉ hiện khi chạy JavaScript', 'HTML gốc gần như không có chữ. Nhiều bot AI không chạy JavaScript nên sẽ thấy trang trắng.', 'Dùng render phía máy chủ (SSR) hoặc trang tĩnh để nội dung có sẵn trong HTML.');
        }

        return ['url' => $res->url, 'title' => $doc->title(), 'checks' => $checks];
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

    /**
     * Tiêu đề phụ: chỉ để thông tin. Google nói không cần chia nhỏ nội dung cho AI và không có độ dài trang lý tưởng;
     * tiêu đề rõ ràng chủ yếu giúp người đọc lướt bài.
     */
    private function headings(HtmlDoc $doc): array
    {
        $subs = array_merge($doc->headings('h2'), $doc->headings('h3'));
        if ($subs === []) {
            return Check::make('headings', Check::INFO, 'Bài không có tiêu đề phụ (H2/H3)', 'Bài là một khối chữ liền, người đọc khó lướt tìm phần mình cần.', 'Với bài dài, chia thành các phần có tiêu đề rõ ràng. Tiêu đề viết đúng câu người đọc hay hỏi thường dễ hiểu nhất.');
        }
        $questions = array_values(array_filter($subs, [self::class, 'isQuestion']));

        return Check::make('headings', Check::INFO, 'Tiêu đề phụ', count($subs).' tiêu đề phụ, '.count($questions).' tiêu đề dạng câu hỏi.'.($questions ? ' Ví dụ: "'.$questions[0].'".' : ''));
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
        ['name' => $author, 'linked' => $linked] = $doc->authorDetails();

        return match (true) {
            $author === null => Check::make('author', Check::WARN, 'Không thấy tên tác giả', 'Hướng dẫn nội dung hữu ích của Google khuyên cho người đọc biết ai viết bài.', 'Hiện tên tác giả trên bài, kèm link tới trang giới thiệu tác giả (kinh nghiệm, chuyên môn), và khai báo "author" trong schema Article (có url hoặc sameAs).'),
            ! $linked => Check::make('author', Check::WARN, 'Tác giả chỉ có tên', "Tác giả: {$author}. Không có link tới trang tác giả hoặc thông tin tác giả trong schema (url, sameAs).", 'Tạo trang giới thiệu tác giả (kinh nghiệm, chuyên môn liên quan tới chủ đề) và đặt link từ tên tác giả; trong schema Article, thêm "url" hoặc "sameAs" cho author.'),
            default => Check::make('author', Check::PASS, 'Có tác giả kèm trang giới thiệu', "Tác giả: {$author}, có link tới trang tác giả hoặc thông tin trong schema."),
        };
    }

    /**
     * Không phạt theo tuổi bài (bài evergreen vẫn tốt, và mốc tuổi dễ khiến người ta đổi ngày giả).
     * Đạt khi có ngày rõ ràng; bài có giá, năm, quy định mà lâu chưa cập nhật thì chỉ nhắc rà lại.
     */
    private function freshness(HtmlDoc $doc): array
    {
        $dates = $doc->dates();
        $published = PageChecks::parseDate($dates['published']);
        $modified = PageChecks::parseDate($dates['modified']);
        $visible = PageChecks::parseDate($doc->visibleDate());
        $latest = collect([$published, $modified, $visible])->filter()->sortByDesc(fn ($d) => $d->timestamp)->first();

        if ($latest === null) {
            return Check::make('freshness', Check::WARN, 'Không thấy ngày đăng hoặc ngày cập nhật', 'Người đọc không biết thông tin được viết hay cập nhật khi nào.', 'Hiện ngày đăng (và ngày cập nhật nếu có sửa) trên bài, và khai báo datePublished, dateModified trong schema Article khớp với ngày hiển thị.');
        }
        $detail = trim(($published ? 'Đăng ngày '.$published->format('d/m/Y').'. ' : '').($modified ? 'Cập nhật ngày '.$modified->format('d/m/Y').'.' : '').(! $published && ! $modified ? 'Ngày hiển thị: '.$latest->format('d/m/Y').'.' : ''));

        $months = config('seocheck.thresholds.fast_topic_months');
        $fastTopic = (bool) preg_match('~(bảng giá|giá bán|giá từ|\bgiá\b.{0,20}(đồng|vnđ|vnd|triệu|nghìn|k\b)|quy định|nghị định|thông tư|lãi suất|tỷ giá|\b20\d{2}\b)~iu', mb_substr($doc->mainText(), 0, 20000));
        if ($fastTopic && $latest->lt(now()->subMonths($months))) {
            return Check::make('freshness', Check::PASS, 'Có ngày rõ ràng', $detail.' Bài có nhắc giá, năm hoặc quy định và đã hơn '.$months.' tháng chưa cập nhật.', 'Nhắc nhở (không trừ điểm): rà lại giá, số liệu, quy định; nếu có thay đổi thì sửa và ghi ngày cập nhật. Không cần đổi ngày nếu nội dung không đổi.');
        }

        return Check::make('freshness', Check::PASS, 'Có ngày rõ ràng', $detail);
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
