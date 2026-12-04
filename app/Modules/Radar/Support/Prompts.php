<?php

namespace App\Modules\Radar\Support;

use App\Modules\Radar\Models\Idea;
use App\Modules\Radar\Models\Trend;
use Illuminate\Support\Collection;

/**
 * Prompt cho các thao tác AI trên web. Cùng tinh thần với prompt của radar (radar/ai/prompts.py)
 * để kết quả thử nghiệm trên web giống với kết quả chạy hằng ngày.
 */
class Prompts
{
    public const SYSTEM = 'Bạn là chuyên gia marketing nội dung cho doanh nghiệp vừa và nhỏ tại Việt Nam. '
        .'Bạn hiểu TikTok, Facebook, YouTube và hành vi tìm kiếm của người Việt. '
        .'Bạn đánh giá thẳng thắn: trend không hợp thì nói không hợp. '
        .'Không đề xuất nội dung vi phạm Luật Quảng cáo Việt Nam (không tuyệt đối hoá như "tốt nhất", "số 1"; '
        .'không nói công dụng chữa bệnh với thực phẩm, mỹ phẩm), không sao chép nội dung của người khác. '
        .'Luôn viết tiếng Việt có dấu.';

    /** @param  array<string, mixed>  $profile */
    public static function profileBlock(array $profile): string
    {
        return "<ho_so_doanh_nghiep>\n".json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)."\n</ho_so_doanh_nghiep>";
    }

    public static function trendLine(Trend $t): array
    {
        return array_filter([
            'id' => $t->id,
            'ten' => $t->label,
            'loai' => $t->kind,
            'chu_de' => $t->topic,
            'giai_doan' => $t->stageLabel(),
            'toc_do_tang' => $t->velocity !== null ? round($t->velocity, 2) : null,
            'nguon' => $t->sources,
            'han_dang' => $t->post_before?->toDateString(),
            'nganh' => $t->industry?->name,
            'khan_gia' => $t->meta['audience'] ?? null,
        ], fn ($v) => $v !== null && $v !== []);
    }

    /** @param  Collection<int, Trend>  $trends */
    public static function scorePrompt(array $profile, Collection $trends): string
    {
        $list = json_encode($trends->map(fn (Trend $t) => self::trendLine($t))->values(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return self::profileBlock($profile)."\n\n<trend>\n{$list}\n</trend>\n\n"
            .'Chấm từng trend cho doanh nghiệp trên: relevance (0-10, liên quan tự nhiên tới sản phẩm và khách hàng), '
            .'fit (0-10, hợp giọng thương hiệu và khả năng sản xuất), risk (rủi ro nếu có, để trống nếu không), '
            .'reason (một câu ngắn giải thích). Trend không liên quan thì cho điểm thấp, đừng cố gán ghép.';
    }

    public static function scoreSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'scores' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'trend_id' => ['type' => 'integer'],
                            'relevance' => ['type' => 'number'],
                            'fit' => ['type' => 'number'],
                            'risk' => ['type' => 'string'],
                            'reason' => ['type' => 'string'],
                        ],
                        'required' => ['trend_id', 'relevance', 'fit', 'reason'],
                    ],
                ],
            ],
            'required' => ['scores'],
        ];
    }

    public static function ideasPrompt(array $profile, Trend $trend, int $count = 3, ?string $extra = null): string
    {
        $t = json_encode(self::trendLine($trend), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return self::profileBlock($profile)."\n\n<trend>\n{$t}\n</trend>\n\n"
            ."Đề xuất {$count} góc triển khai nội dung dựa trên trend này, riêng cho doanh nghiệp trên. "
            .'Mỗi góc gồm: title (tên ý tưởng), format (ví dụ video 15 giây, carousel, livestream), channel (TikTok/Facebook/Instagram/YouTube), '
            .'hook (câu mở đầu 3 giây đầu), script (kịch bản ngắn theo cảnh, quay được bằng điện thoại trong ngày), caption, '
            .'hashtags (5-8, có hashtag ngách tiếng Việt). Ưu tiên ý tưởng dễ làm với năng lực sản xuất đã nêu.'
            .($extra ? "\n\nYêu cầu thêm: {$extra}" : '');
    }

    public static function rewritePrompt(array $profile, Idea $idea, ?string $instruction): string
    {
        $current = json_encode([
            'title' => $idea->title, 'format' => $idea->format, 'channel' => $idea->channel, 'hook' => $idea->hook,
            'script' => $idea->script, 'caption' => $idea->caption, 'hashtags' => $idea->hashtags,
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $trend = $idea->trend ? json_encode(self::trendLine($idea->trend), JSON_UNESCAPED_UNICODE) : 'không gắn trend';

        return self::profileBlock($profile)."\n\n<trend>{$trend}</trend>\n\n<y_tuong_hien_tai>\n{$current}\n</y_tuong_hien_tai>\n\n"
            .'Viết lại ý tưởng trên thành 1 phiên bản mới, khác góc nhìn nhưng vẫn bám trend và doanh nghiệp.'
            .($instruction ? " Yêu cầu của người dùng: {$instruction}" : '');
    }

    public static function ideasSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'ideas' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => ['type' => 'string'],
                            'format' => ['type' => 'string'],
                            'channel' => ['type' => 'string'],
                            'hook' => ['type' => 'string'],
                            'script' => ['type' => 'string'],
                            'caption' => ['type' => 'string'],
                            'hashtags' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                        'required' => ['title', 'format', 'channel', 'hook', 'script', 'caption', 'hashtags'],
                    ],
                ],
            ],
            'required' => ['ideas'],
        ];
    }
}
