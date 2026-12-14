<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Đoán loại trang từ link và HTML:
 * - site: trang chủ → kiểm tra cả website
 * - blog: trang danh sách bài (blog, tin tức, chuyên mục) → kiểm tra vài bài mới nhất
 * - article: một bài viết hoặc một trang nội dung → kiểm tra trang đó
 */
class PageTypeDetector
{
    public const MODES = [
        'site' => 'Cả website',
        'article' => 'Bài viết / một trang',
        'blog' => 'Trang blog (nhiều bài)',
    ];

    public static function detect(string $url, ?HtmlDoc $doc): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
        if ($path === '' || preg_match('~^(index\.(php|html?)|home|trang-chu|vi|en)$~i', $path)) {
            return 'site';
        }
        if ($doc === null) {
            return 'article';
        }

        $types = $doc->schemaTypes();
        $articleSignals = 0;
        if (array_intersect($types, ['Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'Report']) !== []) {
            $articleSignals += 2;
        }
        if ($doc->meta('og:type') === 'article') {
            $articleSignals += 2;
        }
        if ($doc->dates()['published'] !== null) {
            $articleSignals++;
        }

        $listingSignals = 0;
        if ($doc->articleCount() >= 3) {
            $listingSignals += 2;
        }
        if (array_intersect($types, ['CollectionPage', 'Blog', 'ItemList']) !== []) {
            $listingSignals += 2;
        }
        if (preg_match('~(^|/)(blog|tin-tuc|news|bai-viet|kien-thuc|cam-nang|chuyen-muc|danh-muc|category|tag)(/|$)~i', $path) && count(explode('/', $path)) <= 2) {
            $listingSignals++;
        }
        if (preg_match('~/(page/\d+)$|[?&]page=~i', $url)) {
            $listingSignals += 2;
        }

        return $listingSignals > $articleSignals && $listingSignals >= 2 ? 'blog' : 'article';
    }
}
