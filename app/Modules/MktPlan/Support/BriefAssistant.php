<?php

namespace App\Modules\MktPlan\Support;

use App\Modules\MktPlan\Models\Brief;
use App\Modules\MktPlan\Models\BriefInvite;
use App\Modules\SeoCheck\Support\HtmlDoc;
use App\Modules\SeoCheck\Support\SafeFetcher;
use App\Modules\SeoCheck\Support\UnsafeUrlException;
use Throwable;

/**
 * Lớp 1 của brief: đọc website (+ trang blog), số liệu Facebook / Search Console, câu trả lời khách đã gửi qua link brief,
 * rồi nhờ AI soạn bản gợi ý: các ô của brief, giọng thương hiệu, trụ cột nội dung, 1–3 persona.
 * Gợi ý chỉ điền vào ô còn trống trên form, Quản lý xem lại rồi mới lưu.
 */
class BriefAssistant
{
    public function __construct(private SafeFetcher $fetcher, private AiClient $ai) {}

    /**
     * @param  array{business_type?: string, website_url?: ?string, blog_url?: ?string}  $form  giá trị đang có trên form (có thể chưa lưu)
     * @return array{fields: array, voice: array, pillars: array, personas: array, sources: list<string>, warnings: list<string>}
     */
    public function suggest(Brief $brief, array $form, ?int $userId): array
    {
        AiClient::ensureReady();
        $type = in_array($form['business_type'] ?? null, ['b2b', 'b2c'], true) ? $form['business_type'] : $brief->business_type;
        $sources = [];
        $warnings = [];
        $context = [];

        foreach (['website_url' => 'Website', 'blog_url' => 'Trang blog'] as $key => $label) {
            $url = $form[$key] ?? $brief->{$key};
            if (! filled($url)) {
                continue;
            }
            $text = $this->read($url, $warnings, $label);
            if ($text !== null) {
                $context[] = "## {$label} ({$url})\n".$text;
                $sources[] = $label;
            }
        }

        $signals = CompanySignals::for($brief->company);
        $signalText = $signals->text();
        if (! str_contains($signalText, 'Chưa có số liệu')) {
            $sources[] = 'Số liệu Facebook / Search Console';
        }
        $context[] = "## Số liệu từ các kênh đã kết nối\n".$signalText;

        $answers = BriefInvite::where('brief_id', $brief->id)->whereNotNull('submitted_at')->latest('submitted_at')->first();
        if ($answers?->answers) {
            $lines = [];
            foreach (BriefInvite::QUESTIONS as $k => $q) {
                if (filled($answers->answers[$k] ?? null)) {
                    $lines[] = "- {$q['label']} {$answers->answers[$k]}";
                }
            }
            $context[] = "## Khách tự trả lời qua link brief\n".implode("\n", $lines);
            $sources[] = 'Câu trả lời của khách';
        }

        if (! $sources) {
            throw new \RuntimeException('Chưa có gì để AI đọc: nhập link website (hoặc kết nối Facebook / Search Console, hoặc gửi link brief cho khách) rồi thử lại.');
        }

        $current = Prompt::briefText(Prompt::snapshot($brief));
        $prompt = 'Loại hình: '.strtoupper($type)."\n\n"
            ."# Thông tin đã có trong brief (giữ nguyên, chỉ bổ sung phần còn thiếu)\n{$current}\n\n"
            .implode("\n\n", $context)."\n\n"
            ."# Yêu cầu\n"
            .'Soạn bản gợi ý brief marketing cho doanh nghiệp này, chỉ dựa trên thông tin ở trên. Ô nào không đủ căn cứ thì để chuỗi rỗng. '
            .'Sản phẩm, điểm khác biệt: mỗi dòng một ý. Trụ cột nội dung: 3–5 chủ đề lớn, phù hợp khách hàng mục tiêu. '
            .'Persona: 1–3 chân dung khách hàng '.strtoupper($type).', chỉ chọn trong các lựa chọn cho sẵn ở các trường dạng danh sách. '
            .'Giọng thương hiệu: thang 1–5 (1 = bên trái, 5 = bên phải): formal (trang trọng → thân mật), expert (chuyên gia → gần gũi), playful (nghiêm túc → vui vẻ), concise (ngắn gọn → chi tiết).';

        $data = $this->ai->json('brief_suggest', 'structured', Prompt::system(), $prompt, $this->schema($type), [
            'company_id' => $brief->company_id, 'user_id' => $userId,
        ]);

        return [
            'fields' => array_filter([
                'industry' => self::line($data['industry'] ?? ''),
                'products' => self::text($data['products'] ?? ''),
                'usp' => self::text($data['usp'] ?? ''),
                'region' => self::line($data['region'] ?? ''),
                'seasons' => self::text($data['seasons'] ?? ''),
                'offers' => self::text($data['offers'] ?? ''),
                'dos' => self::text($data['dos'] ?? ''),
                'donts' => self::text($data['donts'] ?? ''),
                'primary_cta' => isset(BriefOptions::CTAS[$data['primary_cta'] ?? '']) ? $data['primary_cta'] : null,
            ]),
            'voice' => self::voice($data['voice'] ?? []),
            'pillars' => collect($data['pillars'] ?? [])->map(fn ($p) => ['name' => self::line($p['name'] ?? ''), 'description' => self::line($p['description'] ?? '')])
                ->filter(fn ($p) => $p['name'] !== '')->take(BriefOptions::MAX_PILLARS)->values()->all(),
            'personas' => collect($data['personas'] ?? [])->map(fn ($p) => [
                'name' => self::line($p['name'] ?? ''),
                'data' => PersonaFields::clean($type, (array) ($p['data'] ?? [])),
            ])->filter(fn ($p) => $p['name'] !== '')->take(BriefOptions::MAX_PERSONAS)->values()->all(),
            'business_type' => $type,
            'sources' => $sources,
            'warnings' => $warnings,
        ];
    }

    private function read(string $url, array &$warnings, string $label): ?string
    {
        try {
            $res = $this->fetcher->fetch(SafeFetcher::normalize($url));
        } catch (UnsafeUrlException $e) {
            $warnings[] = "{$label}: ".$e->getMessage();

            return null;
        } catch (Throwable $e) {
            $warnings[] = "{$label}: không tải được trang.";

            return null;
        }
        if (! $res->ok() || ! $res->isHtml()) {
            $warnings[] = "{$label}: không đọc được trang".($res->error ? " ({$res->error})" : ($res->status ? " (mã {$res->status})" : '')).'.';

            return null;
        }
        $doc = new HtmlDoc($res->body, $res->url);
        $head = array_filter([$doc->title(), $doc->metaDescription()]);

        return trim(implode("\n", $head)."\n".$doc->mainOutline(7000));
    }

    private function schema(string $type): array
    {
        $P = Prompt::class;
        $personaProps = [];
        foreach (PersonaFields::flat($type) as $key => $f) {
            $personaProps[$key] = match ($f['type']) {
                'chips' => $P::arr($P::enum($f['options'])),
                'select' => $P::enum($f['options']),
                default => $P::str($f['label']),
            };
        }

        return $P::obj([
            'industry' => $P::str(), 'products' => $P::str(), 'usp' => $P::str(), 'region' => $P::str(),
            'seasons' => $P::str(), 'offers' => $P::str(), 'dos' => $P::str(), 'donts' => $P::str(),
            'primary_cta' => $P::enum(array_keys(BriefOptions::CTAS)),
            'voice' => $P::obj(['formal' => $P::int(), 'expert' => $P::int(), 'playful' => $P::int(), 'concise' => $P::int(), 'pronoun' => $P::enum(BriefOptions::PRONOUNS)]),
            'pillars' => $P::arr($P::obj(['name' => $P::str(), 'description' => $P::str()]), 3, BriefOptions::MAX_PILLARS),
            'personas' => $P::arr($P::obj(['name' => $P::str('VD: Chị Lan, nhân viên văn phòng'), 'data' => $P::obj($personaProps, [])]), 1, BriefOptions::MAX_PERSONAS),
        ]);
    }

    private static function voice(array $v): array
    {
        $out = [];
        foreach (array_keys(BriefOptions::VOICE_AXES) as $axis) {
            if (isset($v[$axis]) && is_numeric($v[$axis])) {
                $out[$axis] = max(1, min(5, (int) $v[$axis]));
            }
        }
        if (in_array($v['pronoun'] ?? null, BriefOptions::PRONOUNS, true)) {
            $out['pronoun'] = $v['pronoun'];
        }

        return $out;
    }

    private static function line(mixed $v): string
    {
        return is_string($v) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $v)), 0, 255) : '';
    }

    private static function text(mixed $v): string
    {
        return is_string($v) ? mb_substr(trim($v), 0, 2000) : '';
    }
}
