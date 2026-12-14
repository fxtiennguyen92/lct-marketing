<?php

namespace App\Modules\SeoCheck\Support;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Các tiêu chí ở cấp trang dùng chung cho trang chủ (SiteAudit) và bài viết (ArticleAudit):
 * snippet (nosnippet, max-snippet, data-nosnippet), soft 404, chuỗi chuyển hướng, canonical, viewport, schema khớp nội dung.
 */
class PageChecks
{
    public function __construct(private SafeFetcher $fetcher) {}

    /** Gộp chỉ thị robots từ thẻ meta và header X-Robots-Tag (viết thường). */
    public static function robotsDirectives(HtmlDoc $doc, FetchResult $res): string
    {
        return trim(($doc->metaRobots() ?? '').', '.strtolower((string) $res->header('x-robots-tag')), ', ');
    }

    /**
     * nosnippet / max-snippet / data-nosnippet. Theo Google, trang phải đủ điều kiện hiển thị kèm snippet
     * mới được làm link nguồn trong AI Overviews và AI Mode; nosnippet còn chặn nội dung làm đầu vào cho các tính năng AI.
     */
    public static function snippet(HtmlDoc $doc, FetchResult $res): array
    {
        $directives = self::robotsDirectives($doc, $res);
        $fix = 'Gỡ "nosnippet" và "max-snippet:0" khỏi thẻ <meta name="robots"> hoặc header X-Robots-Tag (thường do plugin SEO hoặc cấu hình máy chủ). Muốn giấu một đoạn cụ thể thì dùng data-nosnippet cho đoạn đó, không chặn cả trang.';

        if (preg_match('~(^|[\s,:])nosnippet\b~', $directives)) {
            return Check::make('snippet', Check::FAIL, 'Trang chặn snippet (nosnippet)', "Chỉ thị robots: \"{$directives}\". Theo Google, trang không có snippet sẽ không được làm link nguồn trong AI Overviews và AI Mode, và nội dung không được dùng làm đầu vào cho các tính năng AI.", $fix);
        }
        if (preg_match('~max-snippet\s*:\s*(-?\d+)~', $directives, $m)) {
            $max = (int) $m[1];
            if ($max === 0) {
                return Check::make('snippet', Check::FAIL, 'Trang chặn snippet (max-snippet:0)', 'max-snippet:0 có tác dụng như nosnippet: trang không được làm link nguồn trong AI Overviews và AI Mode.', $fix);
            }
            if ($max > 0 && $max < config('seocheck.thresholds.max_snippet_min')) {
                return Check::make('snippet', Check::WARN, "Snippet bị giới hạn {$max} ký tự", "max-snippet:{$max} giới hạn độ dài trích dẫn, kể cả trong AI Overviews và AI Mode, nên nội dung khó được dùng làm câu trả lời.", 'Bỏ giới hạn (max-snippet:-1) hoặc tăng lên đủ dài.');
            }
        }
        $share = $doc->dataNosnippetShare();
        if ($share >= config('seocheck.thresholds.data_nosnippet_share')) {
            return Check::make('snippet', Check::WARN, 'Phần lớn nội dung bị đánh dấu data-nosnippet', 'Khoảng '.round($share * 100).'% nội dung chính nằm trong phần tử data-nosnippet, nên Google không dùng được để trích dẫn.', 'Chỉ dùng data-nosnippet cho đoạn thật sự cần giấu (giá nội bộ, thông tin riêng).');
        }

        return Check::make('snippet', Check::PASS, 'Cho phép hiển thị snippet', 'Không có nosnippet hoặc giới hạn snippet: trang đủ điều kiện làm link nguồn trong AI Overviews và AI Mode.');
    }

    /** Trả mã 200 nhưng nội dung là trang "không tìm thấy". */
    public static function softNotFound(HtmlDoc $doc, string $id): ?array
    {
        return $doc->looksLikeNotFound()
            ? Check::make($id, Check::FAIL, 'Trang báo "không tìm thấy" nhưng trả mã 200 (soft 404)', 'Tiêu đề hoặc H1 có dạng "404 / không tìm thấy" và trang gần như không có nội dung. Google coi đây là soft 404 và không lập chỉ mục.', 'Nếu trang không còn tồn tại, trả mã 404 hoặc 410 (hoặc chuyển hướng 301 sang trang thay thế). Nếu trang vẫn dùng, kiểm tra vì sao nội dung không hiện.')
            : null;
    }

    public static function redirects(FetchResult $res, string $requested): array
    {
        $count = count($res->redirects);
        if ($count === 0) {
            return Check::make('redirects', Check::PASS, 'Không có chuyển hướng', 'Link mở thẳng tới trang, không qua chuyển hướng.');
        }
        $chain = implode(' → ', array_merge(array_column($res->redirects, 'url'), [$res->url]));

        return $count > config('seocheck.thresholds.redirect_chain_max')
            ? Check::make('redirects', Check::WARN, "Chuỗi {$count} lần chuyển hướng", $chain, 'Chuyển hướng thẳng một lần tới địa chỉ cuối (ví dụ http://tenmien.vn → https://www.tenmien.vn/ trong một bước), và sửa link nội bộ trỏ thẳng tới địa chỉ cuối.')
            : Check::make('redirects', Check::PASS, 'Chuyển hướng một lần', $chain);
    }

    public static function viewport(HtmlDoc $doc): array
    {
        $vp = $doc->viewport();
        if ($vp === null) {
            return Check::make('viewport', Check::WARN, 'Thiếu thẻ viewport cho điện thoại', 'Không có <meta name="viewport">: trên điện thoại trang hiện như bản máy tính thu nhỏ. Google lập chỉ mục theo bản điện thoại.', 'Thêm <meta name="viewport" content="width=device-width, initial-scale=1"> vào phần <head> (theme hiện đại thường có sẵn).', '<meta name="viewport" content="width=device-width, initial-scale=1">');
        }

        return str_contains($vp, 'width=device-width')
            ? Check::make('viewport', Check::PASS, 'Có thẻ viewport cho điện thoại', "viewport: \"{$vp}\".")
            : Check::make('viewport', Check::WARN, 'Thẻ viewport chưa đặt theo độ rộng màn hình', "viewport: \"{$vp}\". Nên có width=device-width.", null, '<meta name="viewport" content="width=device-width, initial-scale=1">');
    }

    /**
     * Canonical có trỏ về chính trang không; nếu trỏ sang trang khác cùng website thì tải trang đó xem có bị noindex hay lỗi không.
     */
    public function canonical(HtmlDoc $doc, string $url, bool $home = false): array
    {
        $canonical = $doc->canonical();
        $what = $home ? 'trang chủ' : 'trang';
        if ($canonical === null) {
            return Check::make('canonical', Check::WARN, 'Thiếu thẻ canonical', "Không có <link rel=\"canonical\"> trên {$what}. Khi cùng nội dung có nhiều link (có tham số, có/không www, có/không dấu /), Google phải tự đoán link chính.", 'Thêm thẻ canonical trỏ về chính link của trang. Rank Math/Yoast tự thêm thẻ này.');
        }
        $norm = fn (string $u) => rtrim(strtolower(preg_replace('~^https?://(www\.)?~i', '', strtok($u, '?#'))), '/');
        if ($norm($canonical) === $norm($url)) {
            return Check::make('canonical', Check::PASS, 'Canonical đúng', "Thẻ canonical trỏ về chính {$what} này.");
        }

        // Trỏ sang trang khác: kiểm tra trang đích
        try {
            $target = $this->fetcher->fetch($canonical, ['user_agent' => config('seocheck.fetch.browser_user_agent'), 'timeout' => 8, 'max_bytes' => 1024 * 1024]);
            $targetDoc = $target->ok() && $target->isHtml() ? new HtmlDoc($target->body, $target->url) : null;
            $problem = match (true) {
                ! $target->ok() => $target->status ? "trả mã lỗi HTTP {$target->status}" : 'không tải được',
                $targetDoc && str_contains(self::robotsDirectives($targetDoc, $target), 'noindex') => 'đang bị noindex',
                default => null,
            };
        } catch (UnsafeUrlException) {
            $problem = null;
        }
        if ($problem !== null) {
            return Check::make('canonical', Check::FAIL, 'Canonical trỏ tới trang '.$problem, "Canonical là {$canonical}, nhưng trang đó {$problem}. Google nhận tín hiệu mâu thuẫn và có thể bỏ cả hai.", 'Sửa canonical trỏ về chính trang này, hoặc về một trang đang hoạt động và cho phép lập chỉ mục.');
        }

        return Check::make('canonical', Check::WARN, 'Canonical trỏ sang trang khác', "Canonical là {$canonical}. Google sẽ ưu tiên link đó thay cho trang này.", 'Nếu đây là trang gốc, sửa canonical trỏ về chính nó.');
    }

    /**
     * Schema có khớp với nội dung hiển thị không (nguyên tắc chung về dữ liệu có cấu trúc của Google):
     * tiêu đề trong schema so với H1/title, tên tác giả trong schema có xuất hiện trên trang, ngày trong schema so với ngày hiển thị.
     */
    public static function schemaConsistency(HtmlDoc $doc): ?array
    {
        $problems = [];
        $headline = $doc->schemaHeadline();
        if ($headline !== null) {
            $visible = array_filter(array_merge($doc->headings('h1'), [$doc->title()]));
            $matched = false;
            foreach ($visible as $v) {
                if (self::similar($headline, (string) $v)) {
                    $matched = true;
                }
            }
            if (! $matched && $visible !== []) {
                $problems[] = "tiêu đề trong schema (\"{$headline}\") khác với tiêu đề hiển thị";
            }
        }

        $author = $doc->authorDetails()['name'];
        $schemaAuthor = null;
        foreach ($doc->jsonLd() as $item) {
            $a = $item['author'] ?? null;
            $a = is_array($a) && array_is_list($a) ? ($a[0] ?? null) : $a;
            $a = is_array($a) ? ($a['name'] ?? null) : $a;
            if (is_string($a) && trim($a) !== '') {
                $schemaAuthor = trim($a);
                break;
            }
        }
        if ($schemaAuthor !== null && ! str_contains(mb_strtolower($doc->visibleText()), mb_strtolower($schemaAuthor))) {
            $problems[] = "tác giả trong schema (\"{$schemaAuthor}\") không xuất hiện trên trang";
        }

        $dates = $doc->dates();
        $visibleDate = self::parseDate($doc->visibleDate());
        $schemaDates = array_filter([self::parseDate($dates['published']), self::parseDate($dates['modified'])]);
        if ($visibleDate && $schemaDates !== []) {
            $same = array_filter($schemaDates, fn (Carbon $d) => $d->isSameDay($visibleDate));
            if ($same === []) {
                $problems[] = 'ngày hiển thị ('.$visibleDate->format('d/m/Y').') không khớp ngày trong schema ('.implode(', ', array_map(fn ($d) => $d->format('d/m/Y'), $schemaDates)).')';
            }
        }

        if ($headline === null && $schemaAuthor === null && $schemaDates === []) {
            return null; // không có gì để so
        }

        return $problems === []
            ? Check::make('schema_consistency', Check::PASS, 'Schema khớp với nội dung hiển thị', 'Tiêu đề, tác giả và ngày trong schema khớp với những gì người đọc thấy.')
            : Check::make('schema_consistency', Check::WARN, 'Schema chưa khớp nội dung hiển thị', ucfirst(implode('; ', $problems)).'.', 'Google yêu cầu dữ liệu có cấu trúc mô tả đúng nội dung người đọc nhìn thấy. Sửa schema (thường do plugin SEO tạo) cho khớp, hoặc sửa nội dung hiển thị.');
    }

    public static function parseDate(?string $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse($value) : null;
        } catch (Throwable) {
            return null;
        }
    }

    private static function similar(string $a, string $b): bool
    {
        $na = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $a)));
        $nb = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $b)));
        if ($na === '' || $nb === '') {
            return false;
        }
        if (str_contains($nb, $na) || str_contains($na, $nb)) {
            return true;
        }
        similar_text($na, $nb, $percent);

        return $percent >= 70;
    }
}
