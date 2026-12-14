<?php

namespace App\Modules\SeoCheck\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Đọc các thông tin SEO từ HTML thô (đúng thứ bot không chạy JavaScript nhìn thấy).
 */
class HtmlDoc
{
    private DOMXPath $xpath;

    private ?string $text = null;

    private ?DOMXPath $strippedXpath = null;

    private DOMElement|null|false $main = false;

    public function __construct(private string $html, public readonly string $url)
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // Ép đọc UTF-8 (DOMDocument mặc định hiểu là ISO-8859-1)
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->xpath = new DOMXPath($dom);
    }

    public function title(): ?string
    {
        return $this->firstText('//title');
    }

    public function metaDescription(): ?string
    {
        return $this->meta('description');
    }

    public function metaRobots(): ?string
    {
        $values = [];
        foreach ($this->xpath->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="robots" or translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="googlebot"]') as $node) {
            $values[] = $node->getAttribute('content');
        }

        return $values === [] ? null : strtolower(implode(', ', $values));
    }

    public function meta(string $name): ?string
    {
        $lower = strtolower($name);
        $node = $this->xpath->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="'.$lower.'" or @property="'.$lower.'"]')->item(0);

        return $node instanceof DOMElement ? self::clean($node->getAttribute('content')) : null;
    }

    public function canonical(): ?string
    {
        $node = $this->xpath->query('//link[translate(@rel,"CANONICAL","canonical")="canonical"]')->item(0);

        return $node instanceof DOMElement && $node->getAttribute('href') !== '' ? SafeFetcher::resolveUrl($this->url, $node->getAttribute('href')) : null;
    }

    /** @return list<string> */
    public function headings(string $tag): array
    {
        $out = [];
        foreach ($this->xpath->query('//'.$tag) as $node) {
            $text = self::clean($node->textContent);
            if ($text !== null) {
                $out[] = $text;
            }
        }

        return $out;
    }

    /**
     * Mọi khối JSON-LD đã giải mã, trải phẳng @graph.
     *
     * @return list<array<string, mixed>>
     */
    public function jsonLd(): array
    {
        $items = [];
        foreach ($this->xpath->query('//script[@type="application/ld+json"]') as $node) {
            $data = json_decode(trim($node->textContent), true);
            if (! is_array($data)) {
                continue;
            }
            $queue = array_is_list($data) ? $data : [$data];
            while ($queue !== []) {
                $item = array_shift($queue);
                if (! is_array($item)) {
                    continue;
                }
                if (isset($item['@graph']) && is_array($item['@graph'])) {
                    array_push($queue, ...array_values($item['@graph']));
                }
                if (isset($item['@type'])) {
                    $items[] = $item;
                }
            }
        }

        return $items;
    }

    /** @return list<string> */
    public function schemaTypes(): array
    {
        $types = [];
        foreach ($this->jsonLd() as $item) {
            foreach ((array) $item['@type'] as $type) {
                if (is_string($type)) {
                    $types[] = $type;
                }
            }
        }

        return array_values(array_unique($types));
    }

    /** @return list<array{href: string, text: string}> */
    public function links(): array
    {
        $out = [];
        foreach ($this->xpath->query('//a[@href]') as $node) {
            $href = trim($node->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#') || preg_match('~^(javascript|mailto|tel):~i', $href)) {
                continue;
            }
            $out[] = ['href' => SafeFetcher::resolveUrl($this->url, $href), 'text' => (string) self::clean($node->textContent)];
        }

        return $out;
    }

    /** Bản DOM đã bỏ script, style, noscript, template, svg, iframe: dùng để đếm chữ. */
    private function stripped(): DOMXPath
    {
        if ($this->strippedXpath !== null) {
            return $this->strippedXpath;
        }
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$this->html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xp = new DOMXPath($dom);
        foreach (iterator_to_array($xp->query('//script|//style|//noscript|//template|//svg|//iframe')) as $node) {
            $node->parentNode?->removeChild($node);
        }
        // Thêm khoảng trắng sau mỗi khối để chữ của các khối liền nhau không dính vào nhau khi lấy textContent
        foreach (iterator_to_array($xp->query('//p|//div|//li|//h1|//h2|//h3|//h4|//h5|//h6|//br|//td|//th|//tr|//section|//article|//header|//footer|//blockquote')) as $node) {
            $node->appendChild($dom->createTextNode(' '));
        }

        return $this->strippedXpath = $xp;
    }

    /** Chữ hiển thị trong HTML thô (bỏ script, style, noscript, template, svg). */
    public function visibleText(): string
    {
        if ($this->text !== null) {
            return $this->text;
        }
        $body = $this->stripped()->query('//body')->item(0);

        return $this->text = $body ? trim((string) preg_replace('/\s+/u', ' ', $body->textContent)) : '';
    }

    /**
     * Vùng nội dung chính: thẻ <article> dài nhất, hoặc <main>, hoặc [role=main], cuối cùng là <body>
     * (đã bỏ header, nav, footer, aside khi lấy chữ).
     */
    private function mainNode(): ?DOMElement
    {
        if ($this->main !== false) {
            return $this->main;
        }
        $this->visibleText(); // tính trước, vì bên dưới gỡ header/nav/footer khỏi DOM dùng chung
        $xp = $this->stripped();
        $best = null;
        $bestLength = 0;
        foreach ($xp->query('//article') as $node) {
            $length = mb_strlen(trim($node->textContent));
            if ($length > $bestLength) {
                $best = $node;
                $bestLength = $length;
            }
        }
        if ($best === null || $bestLength < 300) {
            $best = $xp->query('//main')->item(0) ?? $xp->query('//*[@role="main"]')->item(0) ?? $best ?? $xp->query('//body')->item(0);
        }
        if ($best instanceof DOMElement) {
            foreach (iterator_to_array($xp->query('.//header|.//nav|.//footer|.//aside|.//form', $best)) as $node) {
                $node->parentNode?->removeChild($node);
            }
        }

        return $this->main = $best instanceof DOMElement ? $best : null;
    }

    /** Chữ của vùng nội dung chính. */
    public function mainText(): string
    {
        $node = $this->mainNode();

        return $node ? trim((string) preg_replace('/\s+/u', ' ', $node->textContent)) : '';
    }

    /**
     * Nội dung chính dạng văn bản có xuống dòng (tiêu đề đánh dấu bằng #), để gửi cho AI chấm.
     */
    public function mainOutline(int $maxChars = 14000): string
    {
        $node = $this->mainNode();
        if (! $node) {
            return '';
        }
        $lines = [];
        foreach ($this->stripped()->query('.//h1|.//h2|.//h3|.//h4|.//p|.//li|.//tr|.//blockquote', $node) as $el) {
            // Bỏ phần tử nằm trong một phần tử khác cũng được lấy (vd <p> trong <li>)
            if ($el->parentNode && in_array(strtolower($el->parentNode->nodeName), ['li', 'p', 'blockquote'], true) && $el->nodeName === 'p') {
                continue;
            }
            $text = self::clean($el->textContent);
            if ($text === null) {
                continue;
            }
            $lines[] = match (strtolower($el->nodeName)) {
                'h1' => '# '.$text,
                'h2' => '## '.$text,
                'h3', 'h4' => '### '.$text,
                'li' => '- '.$text,
                'tr' => '| '.$text,
                default => $text,
            };
        }
        $out = implode("\n", array_values(array_unique($lines)));

        return mb_strlen($out) > $maxChars ? mb_substr($out, 0, $maxChars)."\n[…bài còn tiếp, đã cắt bớt]" : $out;
    }

    /** Số chữ (âm tiết) của nội dung chính: cách đếm "số từ" thông dụng với tiếng Việt. */
    public function wordCount(): int
    {
        $text = $this->mainText();

        return $text === '' ? 0 : count(preg_split('/\s+/u', $text));
    }

    /** @return array{total: int, missing_alt: int} ảnh trong nội dung chính */
    public function images(): array
    {
        $node = $this->mainNode();
        $total = 0;
        $missing = 0;
        foreach ($node ? $this->stripped()->query('.//img', $node) : [] as $img) {
            $total++;
            if (trim($img->getAttribute('alt')) === '') {
                $missing++;
            }
        }

        return ['total' => $total, 'missing_alt' => $missing];
    }

    /** @return array{internal: int, external: int} link trong nội dung chính */
    public function mainLinks(): array
    {
        $node = $this->mainNode();
        $host = parse_url($this->url, PHP_URL_HOST);
        $internal = 0;
        $external = 0;
        foreach ($node ? $this->stripped()->query('.//a[@href]', $node) : [] as $a) {
            $href = trim($a->getAttribute('href'));
            if ($href === '' || str_starts_with($href, '#') || preg_match('~^(javascript|mailto|tel):~i', $href)) {
                continue;
            }
            parse_url(SafeFetcher::resolveUrl($this->url, $href), PHP_URL_HOST) === $host ? $internal++ : $external++;
        }

        return ['internal' => $internal, 'external' => $external];
    }

    /** Số bảng và danh sách trong nội dung chính */
    public function structureCounts(): array
    {
        $node = $this->mainNode();
        $xp = $this->stripped();

        return [
            'tables' => $node ? $xp->query('.//table', $node)->length : 0,
            'lists' => $node ? $xp->query('.//ul|.//ol', $node)->length : 0,
        ];
    }

    /** Tên tác giả: schema author, meta author, rel=author hoặc phần tử có class "author". */
    public function author(): ?string
    {
        foreach ($this->jsonLd() as $item) {
            $author = $item['author'] ?? null;
            if (is_array($author)) {
                $author = array_is_list($author) ? ($author[0] ?? null) : $author;
                $author = is_array($author) ? ($author['name'] ?? null) : $author;
            }
            if (is_string($author) && trim($author) !== '') {
                return trim($author);
            }
        }
        if ($meta = $this->meta('author')) {
            return $meta;
        }
        $node = $this->xpath->query('//*[@rel="author"] | //*[contains(concat(" ", normalize-space(@class), " "), " author ") or contains(@class, "author-name") or contains(@class, "byline")]')->item(0);

        return $node ? self::clean($node->textContent) : null;
    }

    /** @return array{published: ?string, modified: ?string} ngày đăng và ngày cập nhật (chuỗi gốc) */
    public function dates(): array
    {
        $published = null;
        $modified = null;
        foreach ($this->jsonLd() as $item) {
            $published ??= is_string($item['datePublished'] ?? null) ? $item['datePublished'] : null;
            $modified ??= is_string($item['dateModified'] ?? null) ? $item['dateModified'] : null;
        }
        $published ??= $this->meta('article:published_time');
        $modified ??= $this->meta('article:modified_time') ?? $this->meta('og:updated_time');
        if ($published === null) {
            $time = $this->xpath->query('//time[@datetime]')->item(0);
            $published = $time instanceof DOMElement ? $time->getAttribute('datetime') : null;
        }

        return ['published' => $published, 'modified' => $modified];
    }

    /** Số thẻ <article> (trang danh sách blog thường có nhiều) */
    public function articleCount(): int
    {
        return $this->xpath->query('//article')->length;
    }

    /**
     * Link bài viết trong trang danh sách: ưu tiên link trong các thẻ <article>, cùng tên miền.
     *
     * @return list<string>
     */
    public function articleLinks(): array
    {
        $host = parse_url($this->url, PHP_URL_HOST);
        $self = rtrim(strtok($this->url, '?#'), '/');
        $nodes = $this->xpath->query('//article//a[@href]');
        if ($nodes->length === 0) {
            $nodes = $this->xpath->query('//main//a[@href] | //*[contains(@class,"post")]//a[@href]');
        }
        $out = [];
        foreach ($nodes as $a) {
            $href = SafeFetcher::resolveUrl($this->url, trim($a->getAttribute('href')));
            $href = strtok($href, '#');
            $path = (string) parse_url($href, PHP_URL_PATH);
            if (parse_url($href, PHP_URL_HOST) !== $host || rtrim($href, '/') === $self || $path === '/' || $path === '') {
                continue;
            }
            if (preg_match('~/(tag|tags|category|chuyen-muc|danh-muc|author|tac-gia|page)/|[?&](page|p)=|\.(jpg|jpeg|png|webp|gif|pdf)$~i', $href)) {
                continue;
            }
            $out[$href] = true;
        }

        return array_keys($out);
    }

    /** Tỷ lệ chữ của nội dung chính nằm trong phần tử có data-nosnippet (0..1). */
    public function dataNosnippetShare(): float
    {
        $main = $this->mainText();
        if ($main === '') {
            return 0.0;
        }
        $node = $this->mainNode();
        $hidden = 0;
        foreach ($this->stripped()->query('.//*[@data-nosnippet]', $node) as $el) {
            // Bỏ phần tử nằm trong một phần tử data-nosnippet khác để không đếm hai lần
            if ($el->parentNode instanceof DOMElement && $this->stripped()->query('ancestor::*[@data-nosnippet]', $el)->length > 0) {
                continue;
            }
            $hidden += mb_strlen(trim((string) preg_replace('/\s+/u', ' ', $el->textContent)));
        }

        return min(1.0, $hidden / max(1, mb_strlen($main)));
    }

    /** Nội dung thẻ meta viewport (null nếu không có). */
    public function viewport(): ?string
    {
        $node = $this->xpath->query('//meta[translate(@name,"VIEWPORT","viewport")="viewport"]')->item(0);

        return $node instanceof DOMElement ? strtolower($node->getAttribute('content')) : null;
    }

    /** Có thẻ xác minh Bing Webmaster Tools / Google Search Console trên trang không. */
    public function hasVerification(string $name): bool
    {
        return $this->xpath->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="'.strtolower($name).'"]')->length > 0;
    }

    /** Tiêu đề bài trong schema (headline hoặc name của Article/BlogPosting…). */
    public function schemaHeadline(): ?string
    {
        foreach ($this->jsonLd() as $item) {
            $types = array_filter((array) $item['@type'], 'is_string');
            if (array_intersect($types, ['Article', 'BlogPosting', 'NewsArticle', 'TechArticle']) !== []) {
                $h = $item['headline'] ?? $item['name'] ?? null;
                if (is_string($h) && trim($h) !== '') {
                    return self::clean($h);
                }
            }
        }

        return null;
    }

    /**
     * Tác giả có trang riêng hoặc Person schema có url/sameAs không.
     *
     * @return array{name: ?string, linked: bool}
     */
    public function authorDetails(): array
    {
        $name = $this->author();
        $linked = false;
        foreach ($this->jsonLd() as $item) {
            $author = $item['author'] ?? null;
            $author = is_array($author) && array_is_list($author) ? ($author[0] ?? null) : $author;
            if (is_array($author) && (! empty($author['url']) || ! empty($author['sameAs']))) {
                $linked = true;
            }
        }
        if (! $linked && $this->xpath->query('//a[@rel="author"] | //a[contains(@href,"/author/") or contains(@href,"/tac-gia/") or contains(@href,"/authors/")]')->length > 0) {
            $linked = true;
        }

        return ['name' => $name, 'linked' => $linked];
    }

    /**
     * Ngày hiển thị cho người đọc: thẻ <time> hoặc ngày dạng dd/mm/yyyy ở đầu nội dung chính.
     */
    public function visibleDate(): ?string
    {
        foreach ($this->xpath->query('//time') as $time) {
            $value = $time->getAttribute('datetime') ?: trim($time->textContent);
            if ($value !== '') {
                return $value;
            }
        }
        if (preg_match('~(?<!\d)(\d{1,2})[/.-](\d{1,2})[/.-](20\d{2})(?!\d)~', mb_substr($this->mainText(), 0, 1500), $m)) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return null;
    }

    /** Trang có dấu hiệu là trang "không tìm thấy" (dù trả mã 200): soft 404. */
    public function looksLikeNotFound(): bool
    {
        $marks = '~(\b404\b|không tìm thấy|khong tim thay|không tồn tại|page not found|not found|trang bạn tìm|nothing found)~iu';
        $title = (string) $this->title();
        $h1 = implode(' ', $this->headings('h1'));

        return (preg_match($marks, $title) || preg_match($marks, $h1)) && mb_strlen($this->mainText()) < 1500;
    }

    /** Có dấu hiệu là trang dựng bằng JavaScript (khung rỗng của React/Vue/Next/Nuxt…). */
    public function looksLikeJsShell(): bool
    {
        foreach (['root', 'app', '__next', '__nuxt', 'svelte'] as $id) {
            $node = $this->xpath->query('//*[@id="'.$id.'"]')->item(0);
            if ($node instanceof DOMElement && mb_strlen(trim($node->textContent)) < 40) {
                return true;
            }
        }

        return false;
    }

    private function firstText(string $query): ?string
    {
        $node = $this->xpath->query($query)->item(0);

        return $node ? self::clean($node->textContent) : null;
    }

    private static function clean(?string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return $value === '' ? null : $value;
    }
}
