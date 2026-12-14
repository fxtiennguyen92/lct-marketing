<?php

namespace App\Modules\SeoCheck\Support;

use App\Modules\SeoCheck\Models\SeoCheck;
use RuntimeException;

/**
 * Bước 3: website có được Gemini (tìm kiếm Google) trích dẫn không.
 * 1. Gemini đọc trang chủ, đoán thương hiệu, ngành, khu vực và đặt câu hỏi như khách hàng thật.
 * 2. Hỏi từng câu với Gemini có bật Google Search; xem tên miền có trong nguồn trích dẫn, thương hiệu có được nhắc tên không.
 * Đây là ước lượng cho Google AI (AI Overviews, AI Mode), không phải ChatGPT; kết quả thay đổi theo từng lần hỏi.
 */
class AiVisibility
{
    public function __construct(private SafeFetcher $fetcher, private GeminiClient $gemini) {}

    /**
     * @return array{brand: string, aliases: list<string>, industry: string, area: string, questions: list<string>}
     */
    public function questions(SeoCheck $check, ?int $userId = null): array
    {
        GeminiClient::ensureReady();
        $origin = SiteAudit::origin($check->url);
        $res = $this->fetcher->fetch($origin, ['user_agent' => config('seocheck.fetch.browser_user_agent')]);
        if (! $res->ok()) {
            throw new RuntimeException('Không tải được trang chủ để đặt câu hỏi ('.($res->error ?? 'HTTP '.$res->status).').');
        }
        $doc = new HtmlDoc($res->body, $res->url);
        $count = (int) config('seocheck.gemini.questions');

        $prompt = "Đọc trang chủ dưới đây và cho biết:\n"
            ."- brand: tên thương hiệu/doanh nghiệp; aliases: các cách gọi khác (tên viết tắt, tên không dấu), tối đa 4.\n"
            ."- industry: ngành, sản phẩm/dịch vụ chính (ngắn gọn); area: khu vực phục vụ (nếu không rõ, ghi \"Việt Nam\").\n"
            ."- questions: đúng {$count} câu hỏi tiếng Việt mà khách hàng tiềm năng sẽ hỏi Google hoặc một trợ lý AI khi đang tìm sản phẩm/dịch vụ này. "
            .'Câu hỏi KHÔNG chứa tên thương hiệu (để xem AI có tự giới thiệu doanh nghiệp không). Viết như người thật hỏi, đa dạng: chọn mua, so sánh, giá, địa chỉ/khu vực, kinh nghiệm.'
            ."\n\nURL: {$res->url}\nTitle: ".($doc->title() ?? '')."\n<<<\n".$doc->mainOutline(6000)."\n>>>";

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'brand' => ['type' => 'STRING'],
                'aliases' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'industry' => ['type' => 'STRING'],
                'area' => ['type' => 'STRING'],
                'questions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
            ],
            'required' => ['brand', 'aliases', 'industry', 'area', 'questions'],
        ];
        $data = $this->gemini->json('visibility:questions', 'lite', 'Bạn là chuyên gia nghiên cứu khách hàng cho thị trường Việt Nam. Trả lời ngắn gọn, đúng yêu cầu.', $prompt, $schema, $check->id, $userId);

        $strings = fn ($v) => array_values(array_filter(array_map(fn ($s) => is_string($s) ? trim($s) : '', (array) $v)));

        return [
            'brand' => trim((string) ($data['brand'] ?? '')),
            'aliases' => array_slice($strings($data['aliases'] ?? []), 0, 4),
            'industry' => trim((string) ($data['industry'] ?? '')),
            'area' => trim((string) ($data['area'] ?? '')),
            'questions' => array_slice($strings($data['questions'] ?? []), 0, $count),
        ];
    }

    /**
     * @param  list<string>  $names  tên thương hiệu và các cách gọi khác
     * @return array<string, mixed>
     */
    public function ask(SeoCheck $check, string $question, array $names, ?int $userId = null): array
    {
        $out = $this->gemini->grounded('visibility:ask', 'grade',
            $question."\n\n(Trả lời bằng tiếng Việt như một trợ lý tìm kiếm. Nếu phù hợp, nêu tên các doanh nghiệp, cửa hàng hoặc website cụ thể.)",
            $check->id, $userId);

        $host = self::bareHost($check->host);
        $domains = [];
        $cited = false;
        foreach ($out['sources'] as $source) {
            // Link nguồn của Gemini thường là link chuyển hướng; tên miền thật nằm ở "title"
            $domain = self::bareHost(str_contains($source['title'], '.') && ! str_contains($source['title'], ' ') ? $source['title'] : (string) parse_url($source['uri'], PHP_URL_HOST));
            if ($domain === '' || str_contains($domain, 'vertexaisearch')) {
                $domain = self::bareHost($source['title']);
            }
            $domains[] = $domain;
            if ($domain === $host || str_ends_with($domain, '.'.$host)) {
                $cited = true;
            }
        }

        $text = mb_strtolower($out['text']);
        $mentioned = str_contains($text, $host);
        foreach ($names as $name) {
            $name = mb_strtolower(trim($name));
            if (mb_strlen($name) >= 3 && str_contains($text, $name)) {
                $mentioned = true;
            }
        }

        return [
            'question' => $question,
            'cited' => $cited,
            'mentioned' => $mentioned,
            'sources' => array_values(array_unique(array_filter($domains))),
            'queries' => $out['queries'],
            'answer' => mb_strimwidth(trim($out['text']), 0, 900, '…'),
            'asked_at' => now()->toIso8601String(),
        ];
    }

    /**
     * Đưa câu trả lời đã lưu về dạng ['runs' => [lần => kết quả]] (bản cũ lưu một lần duy nhất).
     *
     * @return array{runs: array<int, array<string, mixed>>}
     */
    public static function normalize(?array $answer): array
    {
        if ($answer === null) {
            return ['runs' => []];
        }

        return isset($answer['runs']) ? $answer : ['runs' => [0 => $answer]];
    }

    /**
     * Tổng hợp các lần hỏi của một câu.
     *
     * @return array{runs: int, cited: int, mentioned: int, sources: array<string, int>, answer: ?string}
     */
    public static function summarize(?array $answer): array
    {
        $runs = self::normalize($answer)['runs'];
        $sources = [];
        foreach ($runs as $r) {
            foreach ($r['sources'] ?? [] as $domain) {
                $sources[$domain] = ($sources[$domain] ?? 0) + 1;
            }
        }
        arsort($sources);
        $last = $runs === [] ? null : end($runs);

        return [
            'runs' => count($runs),
            'cited' => count(array_filter($runs, fn ($r) => ! empty($r['cited']))),
            'mentioned' => count(array_filter($runs, fn ($r) => ! empty($r['cited']) || ! empty($r['mentioned']))),
            'sources' => $sources,
            'answer' => $last['answer'] ?? null,
        ];
    }

    private static function bareHost(string $host): string
    {
        return preg_replace('~^www\.~', '', strtolower(trim($host)));
    }
}
