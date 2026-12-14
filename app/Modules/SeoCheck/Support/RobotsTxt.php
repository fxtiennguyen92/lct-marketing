<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Đọc robots.txt theo cách của Google (RFC 9309):
 * - mỗi nhóm gồm một hoặc nhiều dòng User-agent liền nhau, theo sau là các luật
 * - bot dùng nhóm có tên khớp với nó (không phân biệt hoa thường); không có thì dùng nhóm "*"
 * - nhiều nhóm cùng tên được gộp lại
 * - luật khớp dài nhất thắng; bằng nhau thì Allow thắng; hỗ trợ * và $
 */
class RobotsTxt
{
    /** @var array<string, list<array{allow: bool, path: string}>> tên bot viết thường → luật */
    private array $groups = [];

    /** @var list<string> */
    private array $sitemaps = [];

    public function __construct(string $content)
    {
        $agents = [];
        $inRules = false;

        foreach (preg_split('/\r\n|\r|\n/', $content) as $line) {
            $line = trim((string) preg_replace('/#.*$/', '', $line));
            if ($line === '' || ! str_contains($line, ':')) {
                continue;
            }
            [$key, $value] = array_map('trim', explode(':', $line, 2));
            $key = strtolower($key);

            if ($key === 'sitemap') {
                if ($value !== '') {
                    $this->sitemaps[] = $value;
                }

                continue;
            }

            if ($key === 'user-agent') {
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }
                $agent = strtolower($value);
                $agents[] = $agent;
                $this->groups[$agent] ??= [];

                continue;
            }

            if ($key === 'allow' || $key === 'disallow') {
                $inRules = true;
                // "Disallow:" để trống = không chặn gì
                if ($value === '') {
                    continue;
                }
                foreach ($agents as $agent) {
                    $this->groups[$agent][] = ['allow' => $key === 'allow', 'path' => $value];
                }
            }
        }
    }

    /** @return list<string> */
    public function sitemaps(): array
    {
        return array_values(array_unique($this->sitemaps));
    }

    /** Bot có nhóm riêng (khai báo đích danh) không. */
    public function hasGroupFor(string $bot): bool
    {
        return array_key_exists(strtolower($bot), $this->groups);
    }

    public function isAllowed(string $bot, string $path = '/'): bool
    {
        $bot = strtolower($bot);
        $rules = $this->groups[$bot] ?? $this->groups['*'] ?? [];

        $best = null;
        $bestLength = -1;
        foreach ($rules as $rule) {
            if (! self::matches($rule['path'], $path)) {
                continue;
            }
            $length = strlen($rule['path']);
            if ($length > $bestLength || ($length === $bestLength && $rule['allow'])) {
                $best = $rule;
                $bestLength = $length;
            }
        }

        return $best === null || $best['allow'];
    }

    private static function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        if ($anchored) {
            $pattern = substr($pattern, 0, -1);
        }
        $regex = '~^'.str_replace('\*', '.*', preg_quote($pattern, '~')).($anchored ? '$' : '').'~';

        return (bool) preg_match($regex, $path);
    }
}
