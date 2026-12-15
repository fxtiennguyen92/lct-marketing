<?php

namespace App\Modules\MktPlan\Support;

use App\Modules\MktPlan\Models\Brief;

/**
 * Brief đã đủ thông tin để tạo kế hoạch chưa: % đủ và danh sách còn thiếu, theo từng phần của form.
 */
class Completeness
{
    /**
     * @return array{percent: int, ready: bool, sections: array<string, array{label: string, done: int, total: int, missing: list<string>}>}
     */
    public static function of(?Brief $brief): array
    {
        $sections = [
            'channels' => ['label' => 'Kênh', 'checks' => []],
            'business' => ['label' => 'Doanh nghiệp', 'checks' => []],
            'personas' => ['label' => 'Persona', 'checks' => []],
            'content' => ['label' => 'Định hướng nội dung', 'checks' => []],
        ];
        $add = function (string $section, string $label, bool $ok) use (&$sections) {
            $sections[$section]['checks'][] = [$label, $ok];
        };

        $channels = $brief?->channels ?? [];
        $add('channels', 'Chọn ít nhất 1 kênh', (bool) $channels);
        $urls = ['facebook' => 'facebook_url', 'linkedin' => 'linkedin_url', 'blog' => 'blog_url'];
        foreach ($channels as $channel) {
            if (isset($urls[$channel])) {
                $add('channels', 'Link '.BriefOptions::CHANNELS[$channel]['label'], filled($brief->{$urls[$channel]}));
            }
        }
        $add('channels', 'Link website', filled($brief?->website_url));

        foreach (['industry' => 'Ngành', 'products' => 'Sản phẩm/dịch vụ chính', 'usp' => 'Điểm khác biệt (USP)', 'region' => 'Khu vực phục vụ', 'primary_cta' => 'Hành động muốn khách làm (CTA)'] as $field => $label) {
            $add('business', $label, filled($brief?->{$field}));
        }

        $personas = $brief?->personas ?? collect();
        $add('personas', 'Có ít nhất 1 persona', $personas->isNotEmpty());
        foreach ($personas as $persona) {
            $missing = array_diff(PersonaFields::coreKeys($brief->business_type), array_keys($persona->data ?? []));
            $add('personas', 'Persona "'.$persona->name.'" đủ các ý chính', ! $missing);
        }

        $add('content', 'Giọng thương hiệu và cách xưng hô', filled($brief?->voice['pronoun'] ?? null));
        $add('content', 'Ít nhất 3 trụ cột nội dung', count($brief?->pillars ?? []) >= 3);

        $done = $total = 0;
        $out = [];
        foreach ($sections as $key => $s) {
            $ok = count(array_filter($s['checks'], fn ($c) => $c[1]));
            $done += $ok;
            $total += count($s['checks']);
            $out[$key] = [
                'label' => $s['label'],
                'done' => $ok,
                'total' => count($s['checks']),
                'missing' => array_values(array_map(fn ($c) => $c[0], array_filter($s['checks'], fn ($c) => ! $c[1]))),
            ];
        }
        $percent = $total ? (int) floor($done * 100 / $total) : 0;

        return ['percent' => $percent, 'ready' => $percent === 100, 'sections' => $out];
    }
}
