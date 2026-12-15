<?php

namespace App\Modules\MktPlan\Support;

use App\Modules\MktPlan\Models\Campaign;
use App\Modules\MktPlan\Models\Plan;
use Carbon\CarbonImmutable;

/**
 * Tạo kế hoạch dài hạn bằng AI theo khung SOSTAC, chạy từng bước (mỗi request một bước, tránh bị PHP cắt
 * trên hosting chia sẻ):
 *   1. foundation  Tình hình, Mục tiêu, vai trò từng kênh (+ KPI theo giai đoạn nếu chọn "Có KPI")
 *   2. strategy    Chiến lược, Chiến thuật, Hành động, Kiểm soát
 *   3. campaigns   Chiến dịch Hero / Hub / Help theo giai đoạn
 * Code dựng khung (giai đoạn, kênh, loại chiến dịch, tầng phễu), AI điền nội dung vào khung.
 */
class PlanGenerator
{
    public const STEPS = [
        'foundation' => 'Tình hình, mục tiêu, vai trò từng kênh',
        'strategy' => 'Chiến lược, chiến thuật, hành động, kiểm soát',
        'campaigns' => 'Chiến dịch Hero / Hub / Help',
    ];

    public function __construct(private AiClient $ai) {}

    public function run(Plan $plan, string $step, ?int $userId): void
    {
        $ctx = ['company_id' => $plan->company_id, 'plan_id' => $plan->id, 'user_id' => $userId];
        match ($step) {
            'foundation' => $this->foundation($plan, $ctx),
            'strategy' => $this->strategy($plan, $ctx),
            'campaigns' => $this->campaigns($plan, $ctx),
        };
        $gen = $plan->generation ?? [];
        $gen[$step] = now()->toIso8601String();
        $plan->update(['generation' => $gen]);
    }

    public static function nextStep(Plan $plan): ?string
    {
        foreach (array_keys(self::STEPS) as $step) {
            if (empty($plan->generation[$step])) {
                return $step;
            }
        }

        return null;
    }

    private function header(Plan $plan): string
    {
        $s = $plan->brief_snapshot ?? [];
        $channels = array_map(fn ($c) => BriefOptions::CHANNELS[$c]['label'] ?? $c, $s['channels'] ?? []);
        $periods = implode('; ', array_map(fn ($p) => "{$p['key']} = {$p['label']}", $plan->periods()));

        return "# Brief\n".Prompt::briefText($s)."\n\n"
            ."# Số liệu hiện tại\n".CompanySignals::for($plan->company)->text(false)."\n\n"
            ."# Khung kế hoạch\n"
            ."- Thời gian: {$plan->periodLabel()}\n"
            ."- Giai đoạn: {$periods}\n"
            .'- Kênh: '.implode(', ', $channels)."\n"
            .'- Loại mục tiêu: '.($plan->mode === 'kpi' ? 'Có KPI (mục tiêu SMART có con số)' : 'Định hướng (mô tả định tính, không cam kết con số)')."\n";
    }

    private function foundation(Plan $plan, array $ctx): void
    {
        $P = Prompt::class;
        $channels = $plan->brief_snapshot['channels'] ?? [];
        $schema = [
            'situation' => $P::str('Tình hình: doanh nghiệp, khách hàng mục tiêu, hiện trạng từng kênh, cơ hội và thách thức. 150–250 chữ, gạch đầu dòng.'),
            'objectives' => $P::str('Mục tiêu theo từng giai đoạn. Gạch đầu dòng.'),
            'channel_roles' => $P::obj(array_combine($channels, array_map(fn () => $P::str('Vai trò của kênh trong kế hoạch, 1–2 câu'), $channels)) ?: ['facebook' => $P::str()]),
        ];
        $baselines = CompanySignals::for($plan->company)->baselines();
        if ($plan->mode === 'kpi') {
            $schema['kpis'] = $P::arr($P::obj([
                'period' => $P::enum(array_column($plan->periods(), 'key')),
                'channel' => $P::enum($channels ?: ['facebook']),
                'metric' => $P::str('Tên chỉ số, VD: Người theo dõi mới, Reach mỗi bài, Lượt truy cập blog, Lead'),
                'target' => $P::num('Mục tiêu cho giai đoạn'),
            ]), 1, 30);
        }

        $prompt = $this->header($plan)
            ."\n# Yêu cầu\nViết phần Tình hình và Mục tiêu (khung SOSTAC), và vai trò của từng kênh.\n"
            .($plan->mode === 'kpi'
                ? 'Mục tiêu phải SMART. Đưa ra KPI cho từng giai đoạn và từng kênh (2–4 chỉ số mỗi kênh), tăng dần hợp lý so với số liệu hiện tại; kênh chưa có số liệu thì đặt mục tiêu thận trọng.'
                : 'Mục tiêu viết định tính (nhận biết, tương tác, uy tín, khách tiềm năng…), không đưa con số cam kết.');

        $data = $this->ai->json('plan_foundation', 'structured', Prompt::system(), $prompt, $P::obj($schema), $ctx);

        $sections = $plan->sections ?? [];
        $sections['situation'] = self::clean($data['situation'] ?? '');
        $sections['objectives'] = self::clean($data['objectives'] ?? '');
        $roles = [];
        foreach ($channels as $c) {
            if (filled($data['channel_roles'][$c] ?? null)) {
                $roles[$c] = self::clean($data['channel_roles'][$c]);
            }
        }
        $kpis = null;
        if ($plan->mode === 'kpi') {
            $kpis = [];
            $periodKeys = array_column($plan->periods(), 'key');
            foreach ($data['kpis'] ?? [] as $k) {
                if (! in_array($k['period'] ?? null, $periodKeys, true) || ! in_array($k['channel'] ?? null, $channels, true) || ! filled($k['metric'] ?? null)) {
                    continue;
                }
                $kpis[] = [
                    'period' => $k['period'],
                    'channel' => $k['channel'],
                    'metric' => mb_substr(trim($k['metric']), 0, 120),
                    'baseline' => self::baselineFor($k['channel'], $k['metric'], $baselines),
                    'target' => is_numeric($k['target'] ?? null) ? round((float) $k['target']) : null,
                ];
            }
        }
        $plan->update(['sections' => $sections, 'channel_roles' => $roles, 'kpis' => $kpis]);
    }

    private function strategy(Plan $plan, array $ctx): void
    {
        $P = Prompt::class;
        $prompt = $this->header($plan)
            ."\n# Đã có\n## Tình hình\n".($plan->sections['situation'] ?? '')."\n## Mục tiêu\n".($plan->sections['objectives'] ?? '')
            ."\n\n# Yêu cầu\nViết tiếp các phần Chiến lược, Chiến thuật, Hành động, Kiểm soát (khung SOSTAC), gạch đầu dòng, cụ thể cho doanh nghiệp này.\n"
            .'- Chiến lược: định vị, 2–3 thông điệp chính, cách dùng các trụ cột nội dung, phễu TOFU/MOFU/BOFU.'."\n"
            .'- Chiến thuật: cách triển khai theo từng giai đoạn; nhịp đăng gợi ý: Facebook 3–5 bài/tuần, LinkedIn trang công ty 2–3 bài/tuần, Blog 2–4 bài/tháng, điều chỉnh theo năng lực sản xuất; tỷ lệ nội dung Facebook 70/20/10 và LinkedIn 4-1-1.'."\n"
            .'- Hành động: các việc cần làm theo tháng (chuẩn bị, sản xuất, đăng, quảng cáo).'."\n"
            .'- Kiểm soát: chỉ số theo dõi từng kênh, tần suất xem lại, khi nào điều chỉnh.';
        $data = $this->ai->json('plan_strategy', 'structured', Prompt::system(), $prompt, $P::obj([
            'strategy' => $P::str(), 'tactics' => $P::str(), 'actions' => $P::str(), 'control' => $P::str(),
        ]), $ctx);

        $sections = $plan->sections ?? [];
        foreach (['strategy', 'tactics', 'actions', 'control'] as $k) {
            $sections[$k] = self::clean($data[$k] ?? '');
        }
        $plan->update(['sections' => $sections]);
    }

    private function campaigns(Plan $plan, array $ctx): void
    {
        $P = Prompt::class;
        $channels = $plan->brief_snapshot['channels'] ?? [];
        $personas = array_column($plan->brief_snapshot['personas'] ?? [], 'name');
        $months = array_map(fn ($m) => $m->format('Y-m'), $plan->monthList());
        $schema = $P::arr($P::obj([
            'name' => $P::str('Tên chiến dịch ngắn gọn'),
            'type' => $P::enum(array_keys(Campaign::TYPES)),
            'funnel' => $P::enum(array_keys(Campaign::FUNNELS)),
            'channels' => $P::arr($P::enum($channels ?: ['facebook']), 1),
            'start_month' => $P::enum($months),
            'end_month' => $P::enum($months),
            'objective' => $P::str('Mục tiêu chiến dịch, 1 câu'),
            'key_message' => $P::str('Thông điệp chính, 1 câu'),
            'persona' => $personas ? $P::enum($personas) : $P::str(),
            'description' => $P::str('Ý tưởng triển khai, 2–4 gạch đầu dòng'),
            'ad_objective' => $P::enum(array_keys(Pricing::OBJECTIVES)),
            'kpis' => $P::arr($P::obj(['metric' => $P::str(), 'target' => $P::num()])),
        ], ['name', 'type', 'funnel', 'channels', 'start_month', 'end_month', 'objective', 'key_message', 'persona', 'description', 'ad_objective']), 2, 14);

        $prompt = $this->header($plan)
            ."\n# Chiến lược đã chốt\n".($plan->sections['strategy'] ?? '')."\n## Chiến thuật\n".($plan->sections['tactics'] ?? '')
            ."\n\n# Yêu cầu\nĐề xuất các chiến dịch theo mô hình Hero – Hub – Help:\n"
            ."- Hero: 1 chiến dịch lớn cho mỗi giai đoạn, bám mùa cao điểm/sự kiện/ưu đãi trong brief, kéo dài 2–6 tuần (1–2 tháng).\n"
            ."- Hub: nội dung định kỳ theo trụ cột, chạy suốt kế hoạch trên các kênh mạng xã hội.\n"
            .(in_array('blog', $channels, true) ? "- Help: nội dung giải đáp câu hỏi khách hay tìm trên Google, chủ yếu ở Blog, chạy suốt kế hoạch.\n" : '')
            .'Mỗi chiến dịch gắn một tầng phễu chính và một persona. ad_objective là mục tiêu quảng cáo phù hợp nếu chạy quảng cáo.'
            .($plan->mode === 'kpi' ? ' Thêm 1–3 KPI có con số cho mỗi chiến dịch.' : ' Không cần KPI con số.');

        $data = $this->ai->json('plan_campaigns', 'structured', Prompt::system(), $prompt, $P::obj(['campaigns' => $schema]), $ctx);

        $plan->campaigns()->delete();
        $start = $plan->start_month;
        $end = $plan->endMonth()->endOfMonth();
        foreach (array_values($data['campaigns'] ?? []) as $i => $c) {
            if (! isset(Campaign::TYPES[$c['type'] ?? '']) || ! isset(Campaign::FUNNELS[$c['funnel'] ?? '']) || ! filled($c['name'] ?? null)) {
                continue;
            }
            $from = self::month($c['start_month'] ?? null) ?? $start;
            $to = (self::month($c['end_month'] ?? null) ?? $plan->endMonth())->endOfMonth();
            if ($to < $from) {
                [$from, $to] = [$to->startOfMonth(), $from->endOfMonth()];
            }
            $kpis = collect($c['kpis'] ?? [])->filter(fn ($k) => filled($k['metric'] ?? null))
                ->map(fn ($k) => ['metric' => mb_substr(trim($k['metric']), 0, 120), 'target' => is_numeric($k['target'] ?? null) ? round((float) $k['target']) : null])
                ->values()->all();
            $leadTarget = collect($kpis)->first(fn ($k) => preg_match('/lead|khách tiềm năng|đăng ký|liên hệ/iu', $k['metric']) && $k['target']);
            $plan->campaigns()->create([
                'name' => mb_substr(trim($c['name']), 0, 255),
                'type' => $c['type'],
                'funnel' => $c['funnel'],
                'channels' => array_values(array_intersect($channels, (array) ($c['channels'] ?? []))) ?: $channels,
                'start_date' => ($from < $start ? $start : $from)->toDateString(),
                'end_date' => ($to > $end ? $end : $to)->toDateString(),
                'objective' => self::clean($c['objective'] ?? ''),
                'key_message' => self::clean($c['key_message'] ?? ''),
                'persona_name' => mb_substr((string) ($c['persona'] ?? ''), 0, 255) ?: null,
                'description' => self::clean($c['description'] ?? ''),
                'kpis' => $plan->mode === 'kpi' ? $kpis : null,
                'ad_objective' => isset(Pricing::OBJECTIVES[$c['ad_objective'] ?? '']) ? $c['ad_objective'] : null,
                'lead_target' => $leadTarget ? (int) $leadTarget['target'] : null,
                'sort' => $i,
            ]);
        }
    }

    private static function month(?string $ym): ?CarbonImmutable
    {
        return $ym && preg_match('/^\d{4}-\d{2}$/', $ym) ? CarbonImmutable::createFromFormat('Y-m-d', $ym.'-01')->startOfDay() : null;
    }

    private static function baselineFor(string $channel, string $metric, array $baselines): ?float
    {
        $m = mb_strtolower($metric);
        $map = [
            'fb_followers' => ['facebook', ['theo dõi', 'follow']],
            'fb_reach_per_post' => ['facebook', ['reach', 'tiếp cận']],
            'web_sessions' => ['blog', ['truy cập', 'phiên', 'session', 'traffic']],
            'search_clicks' => ['blog', ['click', 'tìm kiếm']],
        ];
        foreach ($map as $key => [$ch, $words]) {
            if ($ch === $channel && isset($baselines[$key]) && collect($words)->contains(fn ($w) => str_contains($m, $w))) {
                return $baselines[$key]['value'];
            }
        }

        return null;
    }

    public static function clean(mixed $v): string
    {
        return is_string($v) ? mb_substr(trim($v), 0, 6000) : '';
    }
}
