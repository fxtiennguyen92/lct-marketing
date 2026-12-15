<?php

namespace App\Modules\MktPlan\Support;

use App\Modules\MktPlan\Models\Brief;

/**
 * Dựng ngữ cảnh cho prompt: ảnh chụp brief (lưu vào kế hoạch lúc tạo), mô tả dạng chữ, và các hàm dựng schema
 * kiểu OpenAPI của Gemini.
 */
class Prompt
{
    /** Ảnh chụp brief + persona (lưu vào kế hoạch để kế hoạch không đổi khi brief đổi sau này). */
    public static function snapshot(Brief $brief): array
    {
        $brief->loadMissing('personas', 'company');

        return [
            'company' => $brief->company?->name,
            'business_type' => $brief->business_type,
            'channels' => $brief->channels ?? [],
            'website' => $brief->website_url,
            'industry' => $brief->industry,
            'products' => $brief->products,
            'usp' => $brief->usp,
            'region' => $brief->region,
            'seasons' => $brief->seasons,
            'offers' => $brief->offers,
            'primary_cta' => BriefOptions::CTAS[$brief->primary_cta] ?? null,
            'capacity' => array_values(array_map(fn ($c) => BriefOptions::CAPACITY[$c] ?? $c, $brief->capacity ?? [])),
            'voice' => $brief->voice ?? [],
            'pillars' => $brief->pillars ?? [],
            'dos' => $brief->dos,
            'donts' => $brief->donts,
            'banned_words' => $brief->banned_words,
            'personas' => $brief->personas->map(fn ($p) => [
                'name' => $p->name,
                'primary' => $p->is_primary,
                'data' => $p->data ?? [],
            ])->values()->all(),
        ];
    }

    /** Mô tả brief bằng chữ cho prompt. */
    public static function briefText(array $s): string
    {
        $lines = [];
        $add = function (string $label, $value) use (&$lines) {
            if (is_array($value)) {
                $value = implode(', ', array_filter($value, 'is_scalar'));
            }
            if (filled($value)) {
                $lines[] = "- {$label}: ".trim((string) $value);
            }
        };
        $add('Công ty', $s['company'] ?? null);
        $add('Loại hình', strtoupper($s['business_type'] ?? ''));
        $add('Ngành', $s['industry'] ?? null);
        $add('Sản phẩm/dịch vụ', $s['products'] ?? null);
        $add('Điểm khác biệt', $s['usp'] ?? null);
        $add('Khu vực', $s['region'] ?? null);
        $add('Mùa cao điểm, sự kiện', $s['seasons'] ?? null);
        $add('Ưu đãi', $s['offers'] ?? null);
        $add('Hành động chính muốn khách làm (CTA)', $s['primary_cta'] ?? null);
        $add('Năng lực sản xuất', $s['capacity'] ?? []);
        $add('Kênh', array_map(fn ($c) => BriefOptions::CHANNELS[$c]['label'] ?? $c, $s['channels'] ?? []));

        $voice = $s['voice'] ?? [];
        $tone = [];
        foreach (BriefOptions::VOICE_AXES as $axis => [$left, $right]) {
            if (isset($voice[$axis])) {
                $tone[] = match (true) {
                    $voice[$axis] <= 2 => $left,
                    $voice[$axis] >= 4 => $right,
                    default => "cân bằng {$left}/{$right}",
                };
            }
        }
        $add('Giọng thương hiệu', $tone);
        $add('Xưng hô', $voice['pronoun'] ?? null);
        $add('Trụ cột nội dung', array_map(fn ($p) => $p['name'].(! empty($p['description']) ? " ({$p['description']})" : ''), $s['pillars'] ?? []));
        $add('Nên nói', $s['dos'] ?? null);
        $add('Không được nói', $s['donts'] ?? null);
        $add('Từ ngữ cấm', $s['banned_words'] ?? null);

        foreach ($s['personas'] ?? [] as $p) {
            $parts = [];
            $fields = PersonaFields::flat($s['business_type'] ?? 'b2c');
            foreach ($p['data'] ?? [] as $k => $v) {
                $parts[] = ($fields[$k]['label'] ?? $k).': '.(is_array($v) ? implode(', ', $v) : str_replace("\n", '; ', $v));
            }
            $lines[] = '- Persona'.(! empty($p['primary']) ? ' chính' : '').' "'.$p['name'].'": '.implode(' | ', $parts);
        }

        return implode("\n", $lines);
    }

    public static function system(): string
    {
        return 'Bạn là chuyên gia lập kế hoạch marketing cho agency tại Việt Nam, viết bằng tiếng Việt tự nhiên, cụ thể, '
            .'bám sát thông tin doanh nghiệp được cung cấp. Không bịa số liệu, giải thưởng, khách hàng hay cam kết không có trong thông tin. '
            .'Không đưa ra số tiền hay chi phí (chi phí do hệ thống tính riêng). Tuân thủ đúng các khung được yêu cầu.';
    }

    // ---- Schema helpers ----

    public static function obj(array $props, ?array $required = null): array
    {
        return ['type' => 'OBJECT', 'properties' => $props, 'required' => $required ?? array_keys($props)];
    }

    public static function arr(array $items, ?int $min = null, ?int $max = null): array
    {
        return array_filter(['type' => 'ARRAY', 'items' => $items, 'minItems' => $min, 'maxItems' => $max], fn ($v) => $v !== null);
    }

    public static function str(?string $description = null): array
    {
        return array_filter(['type' => 'STRING', 'description' => $description]);
    }

    public static function enum(array $values): array
    {
        return ['type' => 'STRING', 'enum' => array_values($values)];
    }

    public static function int(?string $description = null): array
    {
        return array_filter(['type' => 'INTEGER', 'description' => $description]);
    }

    public static function num(?string $description = null): array
    {
        return array_filter(['type' => 'NUMBER', 'description' => $description]);
    }
}
