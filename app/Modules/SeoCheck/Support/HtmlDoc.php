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

    /** Chữ hiển thị trong HTML thô (bỏ script, style, noscript, template, svg). */
    public function visibleText(): string
    {
        if ($this->text !== null) {
            return $this->text;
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
        $body = $xp->query('//body')->item(0);
        if (! $body) {
            return $this->text = '';
        }

        return $this->text = trim((string) preg_replace('/\s+/u', ' ', $body->textContent));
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
