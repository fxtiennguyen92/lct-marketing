<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Kết luận theo từng công cụ: website có đủ điều kiện xuất hiện trong câu trả lời của công cụ đó không.
 * blocked = bị loại chắc chắn (theo tài liệu chính thức); risk = có nguy cơ; ok = không thấy vấn đề.
 * Một con số điểm chung không cho thấy "Google vẫn được nhưng ChatGPT bị chặn", nên hiện thêm bảng này.
 */
class EngineVerdict
{
    public const ENGINES = [
        'google' => ['label' => 'Google (AI Overviews, AI Mode)', 'bot' => 'Googlebot'],
        'bing' => ['label' => 'Bing, Copilot', 'bot' => 'Bingbot'],
        'chatgpt' => ['label' => 'ChatGPT', 'bot' => 'OAI-SearchBot'],
        'claude' => ['label' => 'Claude', 'bot' => 'Claude-SearchBot'],
        'perplexity' => ['label' => 'Perplexity', 'bot' => 'PerplexityBot'],
    ];

    /** Công cụ mà nếu bị loại thì điểm bị giới hạn (knockout_cap) */
    public const CAP_ENGINES = ['google', 'bing'];

    /**
     * @param  list<array<string, mixed>>  $checks
     * @return array<string, array{label: string, status: string, reasons: list<string>}>
     */
    public static function evaluate(array $checks): array
    {
        $out = [];
        foreach (self::ENGINES as $key => $e) {
            $out[$key] = ['label' => $e['label'], 'status' => 'ok', 'reasons' => []];
        }
        $byId = [];
        foreach ($checks as $c) {
            $byId[$c['id']] = $c;
        }
        $mark = function (array $engines, string $level, string $reason) use (&$out) {
            foreach ($engines as $key) {
                if ($level === 'blocked') {
                    $out[$key]['status'] = 'blocked';
                } elseif ($out[$key]['status'] === 'ok') {
                    $out[$key]['status'] = 'risk';
                }
                $out[$key]['reasons'][] = $reason;
            }
        };
        $all = array_keys(self::ENGINES);
        $failed = fn (string $id) => ($byId[$id]['status'] ?? null) === Check::FAIL;

        if ($failed('home_status') || $failed('page_status')) {
            $mark($all, 'blocked', 'Không tải được trang');
        }
        if ($failed('robots_file')) {
            $mark(['google', 'bing'], 'blocked', 'robots.txt lỗi máy chủ hoặc 429: tạm dừng thu thập cả website');
            $mark(['chatgpt', 'claude', 'perplexity'], 'risk', 'robots.txt bị lỗi');
        }
        if ($failed('noindex')) {
            $mark(['google', 'bing'], 'blocked', 'Trang bị noindex');
            $mark(['chatgpt'], 'risk', 'Trang bị noindex (ChatGPT dựa nhiều vào dữ liệu của Bing)');
        }
        if ($failed('snippet')) {
            $mark(['google'], 'blocked', 'Trang chặn snippet (nosnippet): không được làm link nguồn trong AI Overviews, AI Mode');
            $mark(['bing'], 'risk', 'Trang chặn snippet');
        }

        // Từng bot trong robots.txt và khi thử truy cập
        $robotItems = [];
        foreach ($byId['robots_search_bots']['items'] ?? [] as $item) {
            $robotItems[$item['label']] = $item['status'];
        }
        $accessItems = [];
        foreach ($byId['bot_access']['items'] ?? [] as $item) {
            $accessItems[$item['label']] = $item;
        }
        foreach (self::ENGINES as $key => $e) {
            if (($robotItems[$e['bot']] ?? null) === Check::FAIL) {
                $mark([$key], 'blocked', "robots.txt chặn {$e['bot']}");
            }
            if (($accessItems[$e['bot']]['status'] ?? null) === Check::FAIL) {
                $mark([$key], 'risk', "Có thể bị tường lửa chặn {$e['bot']} (".($accessItems[$e['bot']]['note'] ?? '').')');
            }
        }

        if (in_array($byId['raw_html']['status'] ?? null, [Check::WARN, Check::FAIL], true)) {
            $mark(['chatgpt', 'claude', 'perplexity'], 'risk', 'Nội dung chính ít hoặc chỉ hiện khi chạy JavaScript (bot này thường không chạy JavaScript)');
        }

        return $out;
    }

    /** @param  array<string, array{status: string}>  $verdicts */
    public static function shouldCap(array $verdicts): bool
    {
        foreach (self::CAP_ENGINES as $key) {
            if (($verdicts[$key]['status'] ?? null) === 'blocked') {
                return true;
            }
        }

        return false;
    }
}
