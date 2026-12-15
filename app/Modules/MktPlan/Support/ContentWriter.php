<?php

namespace App\Modules\MktPlan\Support;

use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Models\Post;
use Illuminate\Support\Collection;

/**
 * AI viết nội dung cho lịch đăng:
 *   topics()  một lần cho cả tháng (model "structured"): chủ đề, hook, CTA, mô tả hình ảnh, từ khoá blog
 *   draft()   theo lô (model "write"): bài nháp đầy đủ theo khung AIDA / PAS; bài blog kèm dàn ý, title, meta description
 *   rewrite() một bài, có ghi chú muốn sửa gì (hoặc góp ý của khách)
 * Mỗi lần viết lưu thành một phiên bản (PostVersion) để xem lại / khôi phục.
 */
class ContentWriter
{
    public function __construct(private AiClient $ai) {}

    public static function spec(Post $p): string
    {
        $c = $p->campaign;

        return implode(' | ', array_filter([
            "id={$p->id}",
            Post::CHANNELS[$p->channel]['label'] ?? $p->channel,
            $p->publish_at->format('d/m H:i'),
            'định dạng: '.(Post::FORMATS[$p->format]['label'] ?? $p->format),
            'loại: '.(Post::MIX[$p->mix] ?? $p->mix),
            'phễu: '.strtoupper($p->funnel),
            $p->pillar ? "trụ cột: {$p->pillar}" : null,
            $c ? "chiến dịch: {$c->name} (thông điệp: {$c->key_message})" : null,
            'khung: '.strtoupper($p->framework),
        ]));
    }

    /** Chủ đề cho các bài của tháng (bài đã có tiêu đề thì giữ). */
    public function topics(Plan $plan, Collection $posts, ?int $userId): void
    {
        $todo = $posts->filter(fn ($p) => blank($p->title))->values();
        if ($todo->isEmpty()) {
            return;
        }
        $todo->load('campaign');
        $P = Prompt::class;
        $previous = $plan->posts()->whereNotNull('title')->whereNotIn('id', $todo->pluck('id'))
            ->where('publish_at', '>=', $todo->min('publish_at')->subMonths(2))->pluck('title')->take(60)->implode('; ');
        $queries = in_array('blog', $todo->pluck('channel')->all(), true)
            ? implode(', ', array_column(CompanySignals::for($plan->company)->searchQueries(20), 'query')) : '';

        $prompt = "# Brief\n".Prompt::briefText($plan->brief_snapshot ?? [])
            ."\n\n# Chiến lược\n".mb_substr($plan->sections['strategy'] ?? '', 0, 2500)
            ."\n\n# Các bài cần chủ đề\n".$todo->map(fn ($p) => '- '.self::spec($p))->implode("\n")
            .($previous ? "\n\n# Chủ đề đã dùng gần đây (không lặp lại)\n{$previous}" : '')
            .($queries ? "\n\n# Từ khoá Google đang có hiển thị (ưu tiên cho bài blog)\n{$queries}" : '')
            ."\n\n# Yêu cầu\nĐặt chủ đề cho từng bài (theo id), đúng loại bài, tầng phễu, trụ cột và chiến dịch. "
            .'Bài "Giá trị": hữu ích, không bán hàng. Bài "Bán hàng": nêu rõ ưu đãi/CTA. Bài "Chia sẻ": tuyển chọn, hậu trường, cộng đồng. '
            .'Không trùng chủ đề giữa các bài. Bài blog: chủ đề trả lời một câu hỏi khách hay tìm, kèm từ khoá chính.';

        $data = $this->ai->json('calendar_topics', 'structured', Prompt::system(), $prompt, $P::obj(['posts' => $P::arr($P::obj([
            'id' => $P::int(),
            'title' => $P::str('Chủ đề / tiêu đề bài, dưới 120 ký tự'),
            'hook' => $P::str('Câu mở đầu thu hút'),
            'cta' => $P::str('Lời kêu gọi hành động'),
            'visual_brief' => $P::str('Mô tả hình ảnh/video cần thiết kế, 1–2 câu'),
            'keyword' => $P::str('Từ khoá chính (chỉ bài blog, bài khác để rỗng)'),
        ], ['id', 'title', 'hook', 'cta', 'visual_brief', 'keyword']))]), ['company_id' => $plan->company_id, 'plan_id' => $plan->id, 'user_id' => $userId]);

        $byId = $todo->keyBy('id');
        foreach ($data['posts'] ?? [] as $row) {
            $post = $byId[(int) ($row['id'] ?? 0)] ?? null;
            if (! $post || ! filled($row['title'] ?? null)) {
                continue;
            }
            $meta = $post->blog_meta ?? [];
            if ($post->channel === 'blog' && filled($row['keyword'] ?? null)) {
                $meta['keyword'] = mb_substr(trim($row['keyword']), 0, 120);
            }
            if (filled($row['hook'] ?? null)) {
                $meta['hook'] = mb_substr(trim($row['hook']), 0, 300);
            }
            $post->update([
                'title' => mb_substr(trim($row['title']), 0, 255),
                'cta' => mb_substr(trim((string) ($row['cta'] ?? '')), 0, 255) ?: null,
                'visual_brief' => PlanGenerator::clean($row['visual_brief'] ?? '') ?: null,
                'blog_meta' => $meta ?: null,
            ]);
        }
    }

    /** Viết nháp cho các bài (đã có chủ đề, chưa có nội dung). */
    public function draft(Plan $plan, Collection $posts, ?int $userId): void
    {
        $posts->load('campaign');
        $P = Prompt::class;
        $hasBlog = $posts->contains('channel', 'blog');
        $prompt = "# Brief\n".Prompt::briefText($plan->brief_snapshot ?? [])
            ."\n\n# Bài cần viết\n".$posts->map(fn ($p) => '- '.self::spec($p)."\n  Chủ đề: {$p->title}"
                .(! empty($p->blog_meta['hook']) ? "\n  Hook: {$p->blog_meta['hook']}" : '')
                .($p->cta ? "\n  CTA: {$p->cta}" : '')
                .(! empty($p->blog_meta['keyword']) ? "\n  Từ khoá chính: {$p->blog_meta['keyword']}" : ''))->implode("\n")
            ."\n\n".self::writingRules($hasBlog);

        $props = ['id' => $P::int(), 'body' => $P::str('Nội dung bài hoàn chỉnh, sẵn để đăng'), 'hashtags' => $P::str('3–5 hashtag cách nhau bằng dấu cách, blog để rỗng')];
        if ($hasBlog) {
            $props += ['meta_title' => $P::str('Chỉ bài blog: title dưới 60 ký tự'), 'meta_description' => $P::str('Chỉ bài blog: meta description 140–160 ký tự')];
        }
        $data = $this->ai->json('post_draft', 'write', self::writerSystem(), $prompt, $P::obj(['posts' => $P::arr($P::obj($props, ['id', 'body', 'hashtags']))]),
            ['company_id' => $plan->company_id, 'plan_id' => $plan->id, 'user_id' => $userId]);

        $byId = $posts->keyBy('id');
        foreach ($data['posts'] ?? [] as $row) {
            $post = $byId[(int) ($row['id'] ?? 0)] ?? null;
            if ($post && filled($row['body'] ?? null)) {
                $this->store($post, $row, 'Bản nháp đầu tiên', $userId);
            }
        }
    }

    public function rewrite(Post $post, string $note, ?int $userId): void
    {
        $plan = $post->plan;
        $post->load('campaign');
        $P = Prompt::class;
        $prompt = "# Brief\n".Prompt::briefText($plan->brief_snapshot ?? [])
            ."\n\n# Bài\n- ".self::spec($post)."\n  Chủ đề: {$post->title}"
            ."\n\n# Bản hiện tại\n".($post->body ?: '(chưa có)')
            ."\n\n# Yêu cầu sửa\n".trim($note)
            ."\n\nViết lại toàn bộ bài theo yêu cầu sửa, giữ đúng chủ đề, khung viết và giọng thương hiệu.\n\n".self::writingRules($post->channel === 'blog');
        $props = ['body' => $P::str(), 'hashtags' => $P::str()];
        if ($post->channel === 'blog') {
            $props += ['meta_title' => $P::str(), 'meta_description' => $P::str()];
        }
        $data = $this->ai->json('post_rewrite', 'write', self::writerSystem(), $prompt, $P::obj($props, ['body', 'hashtags']),
            ['company_id' => $plan->company_id, 'plan_id' => $plan->id, 'user_id' => $userId]);
        if (! filled($data['body'] ?? null)) {
            throw new \RuntimeException('AI không trả về nội dung. Hãy thử lại.');
        }
        $this->store($post, $data, mb_substr(trim($note), 0, 1000), $userId);
    }

    private function store(Post $post, array $row, string $note, ?int $userId): void
    {
        $meta = $post->blog_meta ?? [];
        foreach (['meta_title' => 60, 'meta_description' => 170] as $k => $max) {
            if ($post->channel === 'blog' && filled($row[$k] ?? null)) {
                $meta[$k] = mb_substr(trim($row[$k]), 0, $max);
            }
        }
        $post->update([
            'body' => mb_substr(trim($row['body']), 0, 60000),
            'hashtags' => $post->channel === 'blog' ? null : (mb_substr(trim((string) ($row['hashtags'] ?? '')), 0, 500) ?: null),
            'blog_meta' => $meta ?: null,
        ]);
        $post->versions()->create([
            'title' => $post->title,
            'body' => $post->body,
            'hashtags' => $post->hashtags,
            'note' => $note,
            'model' => AiSettings::model('write'),
            'user_id' => $userId,
        ]);
    }

    private static function writerSystem(): string
    {
        return 'Bạn là copywriter tiếng Việt giàu kinh nghiệm cho mạng xã hội và blog. Viết tự nhiên như người thật, đúng giọng thương hiệu và cách xưng hô trong brief, '
            .'không sáo rỗng, không dùng từ ngữ cấm, không bịa số liệu, giải thưởng hay cam kết. Không ghi tên khung (AIDA, PAS) trong bài.';
    }

    private static function writingRules(bool $blog): string
    {
        return "# Quy tắc viết\n"
            ."- Khung AIDA: thu hút chú ý → khơi gợi quan tâm → tạo mong muốn → kêu gọi hành động. Khung PAS: nêu vấn đề → khoét sâu nỗi đau → đưa giải pháp.\n"
            ."- Facebook: 80–200 chữ, câu mở đầu thật cuốn, xuống dòng dễ đọc, emoji vừa phải, kết bằng CTA.\n"
            ."- LinkedIn (trang công ty): 120–250 chữ, chuyên nghiệp, có insight hoặc bài học, ít emoji, kết bằng câu hỏi hoặc CTA.\n"
            .($blog ? "- Blog: 1.000–1.500 chữ, Markdown với tiêu đề ## và ###, đoạn mở đầu trả lời thẳng câu hỏi, mỗi đoạn tự đứng được, có danh sách hoặc bảng khi phù hợp, phần kết có CTA; dùng từ khoá chính tự nhiên.\n" : '');
    }
}
