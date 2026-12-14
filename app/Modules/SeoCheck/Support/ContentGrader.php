<?php

namespace App\Modules\SeoCheck\Support;

use RuntimeException;

/**
 * Dùng Gemini chấm nội dung một trang (trang chủ hoặc bài viết) theo tiêu chí của AI search,
 * chỉ ra đoạn yếu kèm bản viết lại, câu hỏi còn thiếu, gợi ý tiêu đề và mô tả.
 */
class ContentGrader
{
    /**
     * Tiêu chí theo hướng dẫn của Google về nội dung hữu ích và tính năng AI (nội dung "non-commodity",
     * góc nhìn riêng, trải nghiệm thực tế, thông tin chính xác), không theo mẹo chia nhỏ nội dung (chunking).
     */
    public const CRITERIA = [
        'home' => [
            'Nói rõ doanh nghiệp làm gì, cho ai, ở đâu',
            'Thông tin cụ thể, chính xác (sản phẩm/dịch vụ, giá tham khảo, khu vực, cam kết)',
            'Điểm khác biệt và trải nghiệm thật của doanh nghiệp (không phải lời giới thiệu chung chung)',
            'Bằng chứng đáng tin (khách hàng, dự án, đánh giá, chứng nhận, thông tin liên hệ rõ ràng)',
            'Trả lời được những điều khách cần biết trước khi liên hệ hoặc mua',
        ],
        'article' => [
            'Góc nhìn riêng hoặc trải nghiệm thực tế (không chỉ tóm tắt thông tin có sẵn ở nơi khác)',
            'Thông tin chính xác, cụ thể (số liệu, ví dụ, chi tiết thật)',
            'Trả lời đúng và đủ điều người đọc cần',
            'Dễ đọc: nội dung chính rõ ràng, trình bày mạch lạc',
            'Thông tin còn đúng ở thời điểm hiện tại',
        ],
    ];

    private const SYSTEM = <<<'TXT'
Bạn là chuyên gia nội dung và SEO cho thị trường Việt Nam, đánh giá trang web theo hướng dẫn của Google về nội dung hữu ích và tính năng AI tạo sinh (AI Overviews, AI Mode), cũng như cách các trợ lý AI khác chọn nguồn.
Nguyên tắc:
- Theo Google, điều quan trọng nhất là nội dung độc đáo, có giá trị: góc nhìn riêng, trải nghiệm thực tế, chuyên môn thật, không phải thông tin phổ thông ai cũng viết được. Không có độ dài trang lý tưởng, không cần chia nhỏ nội dung cho AI, không cần viết riêng cho AI.
- Đánh giá như một người đọc khó tính: trang có điều gì mà website khác không có? Thông tin có chính xác, cụ thể, đáng tin không?
- Khi viết lại, giữ đúng thông tin của trang. KHÔNG bịa số liệu, giá, tên khách hàng, chứng nhận, trải nghiệm. Chỗ cần thông tin thật mà trang chưa có, ghi dạng [điền: …] để doanh nghiệp tự điền.
- "original" phải trích nguyên văn một đoạn có trong trang (có thể cắt bớt, tối đa khoảng 400 ký tự).
- Viết tiếng Việt tự nhiên, dễ hiểu với chủ doanh nghiệp nhỏ. Nhận xét ngắn gọn, đi thẳng vào vấn đề, không khen xã giao.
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
            ."- weak_passages: tối đa 3 đoạn yếu nhất (chung chung, thiếu thông tin cụ thể, thiếu góc nhìn riêng hoặc có thể sai), trích nguyên văn, nói vấn đề, và viết lại sẵn để dán vào trang.\n"
            ."- missing_questions: tối đa 6 câu khách hàng hay hỏi mà trang chưa trả lời.\n"
            .($kind === 'home' ? "- additions: tối đa 5 nội dung nên bổ sung vào trang chủ để thể hiện điểm khác biệt và độ tin cậy (ví dụ khu vực phục vụ, bảng giá tham khảo, dự án thật, quy trình làm việc).\n" : "- additions: tối đa 5 nội dung nên bổ sung vào bài để có góc nhìn riêng (kinh nghiệm thực tế, số liệu tự đo, ví dụ thật, so sánh cụ thể…).\n")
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
