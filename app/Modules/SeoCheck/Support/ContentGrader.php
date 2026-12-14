<?php

namespace App\Modules\SeoCheck\Support;

use RuntimeException;

/**
 * Dùng Gemini chấm nội dung một trang (trang chủ hoặc bài viết) theo tiêu chí của AI search,
 * chỉ ra đoạn yếu kèm bản viết lại, câu hỏi còn thiếu, gợi ý tiêu đề và mô tả.
 */
class ContentGrader
{
    public const CRITERIA = [
        'home' => [
            'Nói rõ làm gì, cho ai, ở đâu ngay phần đầu',
            'Thông tin cụ thể AI có thể trích (sản phẩm/dịch vụ, giá, khu vực, cam kết)',
            'Bằng chứng tin cậy (số liệu, khách hàng, chứng nhận, đánh giá)',
            'Trả lời các câu khách hay hỏi trước khi mua',
            'Lời kêu gọi hành động rõ ràng',
        ],
        'article' => [
            'Trả lời thẳng ngay câu đầu mỗi phần',
            'Mỗi đoạn tự đứng được, đọc riêng vẫn hiểu',
            'Số liệu, bằng chứng, ví dụ cụ thể',
            'Kinh nghiệm riêng mà website khác không có',
            'Cấu trúc dễ trích: tiêu đề câu hỏi, bảng, danh sách',
        ],
    ];

    private const SYSTEM = <<<'TXT'
Bạn là chuyên gia SEO và nội dung cho thời AI search (Google AI Overviews, AI Mode, ChatGPT, Gemini, Claude, Perplexity), làm việc cho thị trường Việt Nam.
Nhiệm vụ: đánh giá nội dung một trang web và đưa gợi ý sửa cụ thể, viết bằng tiếng Việt tự nhiên, dễ hiểu với chủ doanh nghiệp nhỏ.
Nguyên tắc:
- AI search lấy từng đoạn văn tự đứng được, ưu tiên đoạn trả lời thẳng, có số liệu, có kinh nghiệm thật. Nội dung chung chung, đoạn dẫn dắt sáo rỗng, nhồi từ khoá thì bị bỏ qua.
- Khi viết lại, giữ đúng thông tin của trang. KHÔNG bịa số liệu, giá, tên khách hàng, chứng nhận. Chỗ cần số liệu thật mà trang chưa có, ghi dạng [điền: …] để doanh nghiệp tự điền.
- "original" phải trích nguyên văn một đoạn có trong trang (có thể cắt bớt, tối đa khoảng 400 ký tự).
- Nhận xét ngắn gọn, đi thẳng vào vấn đề, không khen xã giao.
TXT;

    public function __construct(private SafeFetcher $fetcher, private GeminiClient $gemini) {}

    /**
     * @param  'home'|'article'  $kind
     * @return array<string, mixed>
     */
    public function grade(string $url, string $kind, ?int $checkId = null, ?int $userId = null): array
    {
        GeminiClient::ensureReady();
        $res = $this->fetcher->fetch($url, ['user_agent' => config('seocheck.fetch.browser_user_agent')]);
        if (! $res->ok() || ! $res->isHtml()) {
            throw new RuntimeException('Không tải được trang để chấm nội dung ('.($res->error ?? 'HTTP '.$res->status).').');
        }
        $doc = new HtmlDoc($res->body, $res->url);
        $outline = $doc->mainOutline(14000);
        if (mb_strlen($outline) < 80) {
            throw new RuntimeException('Trang gần như không có chữ trong HTML (có thể nội dung chỉ hiện khi chạy JavaScript), nên không chấm được.');
        }

        $criteria = self::CRITERIA[$kind];
        $what = $kind === 'home' ? 'TRANG CHỦ của một doanh nghiệp' : 'BÀI VIẾT/BÀI BLOG';
        $prompt = "Đánh giá {$what} dưới đây.\n\n"
            ."Chấm từng tiêu chí sau, điểm 0–10, kèm nhận xét 1–2 câu (giữ đúng tên tiêu chí):\n- ".implode("\n- ", $criteria)."\n\n"
            ."Sau đó:\n"
            ."- weak_passages: tối đa 3 đoạn yếu nhất (trích nguyên văn), nói vấn đề, và viết lại sẵn để dán vào trang.\n"
            ."- missing_questions: tối đa 6 câu khách hàng hay hỏi mà trang chưa trả lời.\n"
            .($kind === 'home' ? "- additions: tối đa 5 nội dung nên bổ sung vào trang chủ (ví dụ khu vực phục vụ, bảng giá tham khảo, quy trình làm việc, câu hỏi thường gặp).\n" : "- additions: tối đa 5 nội dung nên bổ sung vào bài (bảng so sánh, số liệu, kinh nghiệm thực tế…).\n")
            ."- title_suggestion và meta_description_suggestion: đề xuất mới (title 30–65 ký tự, mô tả 120–160 ký tự), không bịa thông tin.\n"
            ."- summary: 1–2 câu nhận xét chung.\n\n"
            ."URL: {$res->url}\n"
            .'Title hiện tại: '.($doc->title() ?? '(không có)')."\n"
            .'Meta description hiện tại: '.($doc->metaDescription() ?? '(không có)')."\n\n"
            ."Nội dung chính (# là tiêu đề, - là mục danh sách):\n<<<\n{$outline}\n>>>";

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'summary' => ['type' => 'STRING'],
                'criteria' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                    'name' => ['type' => 'STRING'], 'score' => ['type' => 'INTEGER'], 'comment' => ['type' => 'STRING'],
                ], 'required' => ['name', 'score', 'comment']]],
                'weak_passages' => ['type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                    'original' => ['type' => 'STRING'], 'problem' => ['type' => 'STRING'], 'rewrite' => ['type' => 'STRING'],
                ], 'required' => ['original', 'problem', 'rewrite']]],
                'missing_questions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'additions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'title_suggestion' => ['type' => 'STRING'],
                'meta_description_suggestion' => ['type' => 'STRING'],
            ],
            'required' => ['summary', 'criteria', 'weak_passages', 'missing_questions', 'additions', 'title_suggestion', 'meta_description_suggestion'],
        ];

        $data = $this->gemini->json('content:'.$kind, 'grade', self::SYSTEM, $prompt, $schema, $checkId, $userId);

        $clean = fn ($v) => is_string($v) ? trim($v) : '';
        $list = fn ($v, int $max) => array_values(array_slice(array_filter(array_map($clean, (array) $v)), 0, $max));

        return [
            'url' => $res->url,
            'title' => $doc->title(),
            'kind' => $kind,
            'summary' => $clean($data['summary'] ?? ''),
            'criteria' => array_values(array_map(fn ($c) => [
                'name' => $clean($c['name'] ?? ''),
                'score' => max(0, min(10, (int) ($c['score'] ?? 0))),
                'comment' => $clean($c['comment'] ?? ''),
            ], array_filter((array) ($data['criteria'] ?? []), 'is_array'))),
            'weak_passages' => array_values(array_slice(array_map(fn ($p) => [
                'original' => $clean($p['original'] ?? ''),
                'problem' => $clean($p['problem'] ?? ''),
                'rewrite' => $clean($p['rewrite'] ?? ''),
            ], array_filter((array) ($data['weak_passages'] ?? []), 'is_array')), 0, 3)),
            'missing_questions' => $list($data['missing_questions'] ?? [], 6),
            'additions' => $list($data['additions'] ?? [], 5),
            'title_suggestion' => $clean($data['title_suggestion'] ?? ''),
            'meta_description_suggestion' => $clean($data['meta_description_suggestion'] ?? ''),
            'graded_at' => now()->toIso8601String(),
        ];
    }
}
