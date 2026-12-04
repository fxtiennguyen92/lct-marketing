<?php

namespace App\Modules\Radar\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Radar\Models\AiCall;
use App\Modules\Radar\Models\Command;
use App\Modules\Radar\Models\CompanyModule;
use App\Modules\Radar\Models\Competitor;
use App\Modules\Radar\Models\Idea;
use App\Modules\Radar\Models\Industry;
use App\Modules\Radar\Models\Plan;
use App\Modules\Radar\Models\Profile;
use App\Modules\Radar\Models\RawItem;
use App\Modules\Radar\Models\Run;
use App\Modules\Radar\Models\RunStep;
use App\Modules\Radar\Models\Score;
use App\Modules\Radar\Models\Source;
use App\Modules\Radar\Models\Trend;
use App\Modules\Radar\Models\TrendPoint;
use App\Modules\Radar\Support\AiClient;
use App\Modules\Radar\Support\RadarAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * API cho chương trình radar. Mọi request đã được VerifyRadarSignature kiểm tra chữ ký.
 *
 * Nguyên tắc: radar có thể gửi lại cùng dữ liệu nhiều lần (mất mạng, chạy lại) → mọi thao tác ghi
 * đều là upsert theo khoá tự nhiên, gửi lại không sinh bản ghi trùng.
 * Dữ liệu admin tự chỉnh trên web (ẩn/ghim trend, phản hồi dùng/bỏ qua, trạng thái ý tưởng) không bị ghi đè.
 */
class RadarApiController extends Controller
{
    /** Cấu hình cho radar: ngành, nguồn 3 tầng, công ty đã bật module kèm hồ sơ, đối thủ, phản hồi. */
    public function config(): JsonResponse
    {
        $companyIds = CompanyModule::where('module', RadarAccess::MODULE)->pluck('company_id');
        $companies = Company::whereIn('id', $companyIds)->where('is_active', true)->get();
        $profiles = Profile::with('industry')->whereIn('company_id', $companyIds)->get()->keyBy('company_id');
        $competitors = Competitor::whereIn('company_id', $companyIds)->get()->groupBy('company_id');
        $feedback = Score::whereIn('company_id', $companyIds)->where('status', '!=', 'new')
            ->with('trend:id,key,kind,topic')->get()->groupBy('company_id');

        return response()->json([
            'server_time' => now()->toIso8601String(),
            'settings' => [
                'raw_retention_days' => (int) config('radar.raw_retention_days'),
                'max_batch' => (int) config('radar.max_batch'),
            ],
            'industries' => Industry::where('is_active', true)->get()->map(fn (Industry $i) => [
                'id' => $i->id, 'slug' => $i->slug, 'name' => $i->name, 'description' => $i->description,
                'seasonal_events' => $i->seasonal_events ?? [], 'banned_terms' => $i->banned_terms ?? [],
                'content_formats' => $i->content_formats ?? [],
            ]),
            'sources' => Source::where('is_active', true)->get()->map(fn (Source $s) => [
                'id' => $s->id, 'scope' => $s->company_id ? 'company' : ($s->industry_id ? 'industry' : 'system'),
                'company_id' => $s->company_id, 'industry_id' => $s->industry_id,
                'type' => $s->type, 'value' => $s->value, 'label' => $s->label,
            ]),
            'companies' => $companies->map(fn (Company $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'website' => $c->website,
                'brand_keywords' => $c->brand_keywords ?? [],
                'industry_id' => $profiles[$c->id]->industry_id ?? null,
                'profile' => isset($profiles[$c->id]) ? $profiles[$c->id]->describe() : [],
                'competitors' => ($competitors[$c->id] ?? collect())->map(fn ($x) => Arr::only($x->toArray(), ['id', 'name', 'facebook_page', 'tiktok_handle', 'website', 'notes']))->values(),
                'feedback' => ($feedback[$c->id] ?? collect())->filter(fn ($s) => $s->trend)->map(fn (Score $s) => [
                    'trend_key' => $s->trend->key, 'kind' => $s->trend->kind, 'topic' => $s->trend->topic, 'status' => $s->status,
                ])->values(),
            ])->values(),
            'hidden_trend_keys' => Trend::where('is_hidden', true)->pluck('key'),
            'pinned_trend_keys' => Trend::where('is_pinned', true)->pluck('key'),
        ]);
    }

    /** Tạo hoặc cập nhật một lần chạy, kèm các bước. */
    public function run(Request $request): JsonResponse
    {
        $data = $request->validate([
            'uuid' => ['required', 'uuid'],
            'trigger' => ['nullable', 'string', 'max:20'],
            'host' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:running,success,partial,failed'],
            'started_at' => ['nullable', 'date'],
            'finished_at' => ['nullable', 'date'],
            'summary' => ['nullable', 'array'],
            'error' => ['nullable', 'string'],
            'steps' => ['array', 'max:200'],
            'steps.*.step' => ['required', 'string', 'max:60'],
            'steps.*.status' => ['required', 'string', 'max:20'],
        ]);

        $run = Run::firstOrNew(['uuid' => $data['uuid']]);
        $run->fill(array_filter(Arr::only($data, ['trigger', 'host', 'status', 'summary', 'error']), fn ($v) => $v !== null));
        $run->started_at = isset($data['started_at']) ? CarbonImmutable::parse($data['started_at']) : ($run->started_at ?? now());
        if (isset($data['finished_at'])) {
            $run->finished_at = CarbonImmutable::parse($data['finished_at']);
        }
        $run->save();

        foreach ($request->input('steps', []) as $step) {
            RunStep::updateOrCreate(['run_id' => $run->id, 'step' => $step['step']], [
                'status' => $step['status'],
                'records' => (int) ($step['records'] ?? 0),
                'started_at' => isset($step['started_at']) ? CarbonImmutable::parse($step['started_at']) : null,
                'finished_at' => isset($step['finished_at']) ? CarbonImmutable::parse($step['finished_at']) : null,
                'error' => $step['error'] ?? null,
                'meta' => $step['meta'] ?? null,
            ]);
        }

        return response()->json(['ok' => true, 'run_id' => $run->id]);
    }

    public function rawItems(Request $request): JsonResponse
    {
        $request->validate([
            'items' => ['required', 'array', 'max:'.config('radar.max_batch')],
            'items.*.source' => ['required', 'string', 'max:40'],
            'items.*.kind' => ['required', 'string', 'max:40'],
            'items.*.external_key' => ['required', 'string', 'max:191'],
            'items.*.collected_at' => ['required', 'date'],
            'items.*.payload' => ['present', 'array'],
        ]);
        $runId = $this->runId($request);
        $industries = Industry::pluck('id', 'slug');
        $companyIds = Company::pluck('id')->flip();
        $now = now()->format('Y-m-d H:i:s');

        $rows = collect($request->input('items'))->map(function (array $i) use ($runId, $industries, $companyIds, $now) {
            // Ngày thu theo giờ của máy radar (giờ Việt Nam), để khớp với raw_refs mà radar gửi kèm trend
            $local = CarbonImmutable::parse($i['collected_at']);
            $at = $local->setTimezone(config('app.timezone'));

            return [
                'source' => $i['source'],
                'kind' => $i['kind'],
                'external_key' => mb_substr($i['external_key'], 0, 191),
                'collected_date' => isset($i['collected_date']) ? substr((string) $i['collected_date'], 0, 10) : $local->toDateString(),
                'collected_at' => $at->format('Y-m-d H:i:s'),
                'industry_id' => $industries[$i['industry_slug'] ?? ''] ?? null,
                'company_id' => isset($i['company_id'], $companyIds[$i['company_id']]) ? (int) $i['company_id'] : null,
                'title' => isset($i['title']) ? mb_substr((string) $i['title'], 0, 500) : null,
                'metric' => isset($i['metric']) && is_numeric($i['metric']) ? (float) $i['metric'] : null,
                'payload' => json_encode($i['payload'], JSON_UNESCAPED_UNICODE),
                'run_id' => $runId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        });

        foreach ($rows->chunk(100) as $chunk) {
            RawItem::upsert($chunk->values()->all(), ['source', 'kind', 'external_key', 'collected_date'],
                ['collected_at', 'industry_id', 'company_id', 'title', 'metric', 'payload', 'run_id', 'updated_at']);
        }

        return response()->json(['ok' => true, 'saved' => $rows->count()]);
    }

    public function trends(Request $request): JsonResponse
    {
        $request->validate([
            'trends' => ['required', 'array', 'max:'.config('radar.max_batch')],
            'trends.*.key' => ['required', 'string', 'max:191'],
            'trends.*.label' => ['required', 'string', 'max:255'],
            'trends.*.kind' => ['required', 'string', 'max:30'],
        ]);
        $industries = Industry::pluck('id', 'slug');
        $saved = 0;

        DB::transaction(function () use ($request, $industries, &$saved) {
            foreach ($request->input('trends') as $t) {
                $trend = Trend::firstOrNew(['key' => $t['key']]);
                // Không đụng is_hidden, is_pinned, admin_note: do admin quản lý trên web
                $trend->fill([
                    'label' => mb_substr($t['label'], 0, 255),
                    'kind' => $t['kind'],
                    'industry_id' => $industries[$t['industry_slug'] ?? ''] ?? null,
                    'topic' => $t['topic'] ?? null,
                    'sources' => $t['sources'] ?? [],
                    'velocity' => $t['velocity'] ?? null,
                    'stage' => $t['stage'] ?? null,
                    'latest_value' => $t['latest_value'] ?? null,
                    'post_before' => $t['post_before'] ?? null,
                    'first_seen_at' => isset($t['first_seen_at']) ? CarbonImmutable::parse($t['first_seen_at']) : ($trend->first_seen_at ?? now()),
                    'last_seen_at' => isset($t['last_seen_at']) ? CarbonImmutable::parse($t['last_seen_at']) : now(),
                    'meta' => $t['meta'] ?? null,
                ]);
                $trend->save();

                $points = collect($t['points'] ?? [])->filter(fn ($p) => isset($p['date'], $p['value']) && is_numeric($p['value']))
                    ->map(fn ($p) => ['trend_id' => $trend->id, 'date' => substr((string) $p['date'], 0, 10), 'value' => (float) $p['value']])
                    ->unique('date')->values();
                if ($points->isNotEmpty()) {
                    TrendPoint::upsert($points->all(), ['trend_id', 'date'], ['value']);
                }

                $refs = collect($t['raw_refs'] ?? [])->take(200);
                if ($refs->isNotEmpty()) {
                    $ids = $refs->map(fn ($r) => RawItem::where('source', $r['source'] ?? '')->where('kind', $r['kind'] ?? '')
                        ->where('external_key', $r['external_key'] ?? '')->whereDate('collected_date', $r['collected_date'] ?? '')
                        ->value('id'))->filter()->unique();
                    $trend->rawItems()->syncWithoutDetaching($ids->all());
                }
                $saved++;
            }
        });

        return response()->json(['ok' => true, 'saved' => $saved]);
    }

    public function scores(Request $request): JsonResponse
    {
        $request->validate([
            'scores' => ['required', 'array', 'max:'.config('radar.max_batch')],
            'scores.*.company_id' => ['required', 'integer'],
            'scores.*.trend_key' => ['required', 'string'],
        ]);
        $runId = $this->runId($request);
        $trendIds = Trend::whereIn('key', collect($request->input('scores'))->pluck('trend_key'))->pluck('id', 'key');
        $companyIds = Company::pluck('id')->flip();
        $saved = 0;

        foreach ($request->input('scores') as $s) {
            $trendId = $trendIds[$s['trend_key']] ?? null;
            if (! $trendId || ! isset($companyIds[$s['company_id']])) {
                continue;
            }
            // status / feedback do người dùng đặt → giữ nguyên
            Score::updateOrCreate(['company_id' => $s['company_id'], 'trend_id' => $trendId], [
                'rule_pass' => (bool) ($s['rule_pass'] ?? true),
                'rule_note' => isset($s['rule_note']) ? mb_substr($s['rule_note'], 0, 255) : null,
                'similarity' => $s['similarity'] ?? null,
                'base_score' => $s['base_score'] ?? null,
                'ai_score' => $s['ai_score'] ?? null,
                'ai_reason' => $s['ai_reason'] ?? null,
                'ai_risk' => isset($s['ai_risk']) ? mb_substr($s['ai_risk'], 0, 255) : null,
                'final_score' => $s['final_score'] ?? null,
                'run_id' => $runId,
                'scored_at' => isset($s['scored_at']) ? CarbonImmutable::parse($s['scored_at']) : now(),
            ]);
            $saved++;
        }

        return response()->json(['ok' => true, 'saved' => $saved]);
    }

    public function ideas(Request $request): JsonResponse
    {
        $request->validate([
            'ideas' => ['required', 'array', 'max:'.config('radar.max_batch')],
            'ideas.*.external_key' => ['required', 'string', 'max:191'],
            'ideas.*.company_id' => ['required', 'integer'],
            'ideas.*.title' => ['required', 'string'],
        ]);
        $runId = $this->runId($request);
        $trendIds = Trend::whereIn('key', collect($request->input('ideas'))->pluck('trend_key')->filter())->pluck('id', 'key');
        $companyIds = Company::pluck('id')->flip();
        $saved = 0;

        foreach ($request->input('ideas') as $i) {
            if (! isset($companyIds[$i['company_id']])) {
                continue;
            }
            $planId = isset($i['plan_month'])
                ? Plan::where('company_id', $i['company_id'])->whereDate('month', CarbonImmutable::parse($i['plan_month'])->startOfMonth())->value('id')
                : null;
            $idea = Idea::firstOrNew(['external_key' => $i['external_key']]);
            $idea->fill([
                'company_id' => $i['company_id'],
                'trend_id' => $trendIds[$i['trend_key'] ?? ''] ?? null,
                'plan_id' => $planId,
                'title' => mb_substr($i['title'], 0, 255),
                'format' => $i['format'] ?? null,
                'channel' => $i['channel'] ?? null,
                'hook' => $i['hook'] ?? null,
                'script' => $i['script'] ?? null,
                'caption' => $i['caption'] ?? null,
                'hashtags' => $i['hashtags'] ?? [],
                'post_before' => $i['post_before'] ?? null,
                'origin' => 'radar',
                'run_id' => $runId,
            ]);
            $idea->save();
            $saved++;
        }

        return response()->json(['ok' => true, 'saved' => $saved]);
    }

    public function plans(Request $request): JsonResponse
    {
        $request->validate([
            'plans' => ['required', 'array', 'max:100'],
            'plans.*.company_id' => ['required', 'integer'],
            'plans.*.month' => ['required', 'date'],
        ]);
        $runId = $this->runId($request);
        $companyIds = Company::pluck('id')->flip();
        $saved = 0;

        foreach ($request->input('plans') as $p) {
            if (! isset($companyIds[$p['company_id']])) {
                continue;
            }
            $month = CarbonImmutable::parse($p['month'])->startOfMonth();
            $plan = Plan::where('company_id', $p['company_id'])->whereDate('month', $month)->first() ?? new Plan(['company_id' => $p['company_id'], 'month' => $month]);
            $plan->fill([
                'summary' => $p['summary'] ?? null,
                'pillars' => $p['pillars'] ?? [],
                'items' => $p['items'] ?? [],
                'run_id' => $runId,
            ])->save();
            $saved++;
        }

        return response()->json(['ok' => true, 'saved' => $saved]);
    }

    public function aiCalls(Request $request): JsonResponse
    {
        $request->validate([
            'calls' => ['required', 'array', 'max:'.config('radar.max_batch')],
            'calls.*.external_key' => ['required', 'string', 'max:191'],
            'calls.*.purpose' => ['required', 'string', 'max:40'],
            'calls.*.model' => ['required', 'string', 'max:80'],
        ]);
        $runId = $this->runId($request);
        $companyIds = Company::pluck('id')->flip();

        foreach ($request->input('calls') as $c) {
            $tokens = [
                'input_tokens' => (int) ($c['input_tokens'] ?? 0),
                'output_tokens' => (int) ($c['output_tokens'] ?? 0),
                'cache_read_tokens' => (int) ($c['cache_read_tokens'] ?? 0),
                'cache_write_tokens' => (int) ($c['cache_write_tokens'] ?? 0),
            ];
            AiCall::updateOrCreate(['external_key' => $c['external_key']], $tokens + [
                'run_id' => $runId,
                'company_id' => isset($c['company_id'], $companyIds[$c['company_id']]) ? (int) $c['company_id'] : null,
                'origin' => 'radar',
                'purpose' => $c['purpose'],
                'model' => $c['model'],
                'batch' => (bool) ($c['batch'] ?? false),
                'prompt' => $c['prompt'] ?? null,
                'response' => $c['response'] ?? null,
                'cost_usd' => $c['cost_usd'] ?? AiClient::cost($c['model'], ...array_values($tokens)),
                'duration_ms' => $c['duration_ms'] ?? null,
                'status' => $c['status'] ?? 'ok',
                'error' => $c['error'] ?? null,
                'called_at' => isset($c['called_at']) ? CarbonImmutable::parse($c['called_at']) : now(),
            ]);
        }

        return response()->json(['ok' => true, 'saved' => count($request->input('calls'))]);
    }

    /** Radar hỏi lệnh đang chờ (chế độ lắng nghe). Mỗi lệnh chỉ giao cho một lần hỏi. */
    public function nextCommand(): JsonResponse
    {
        $command = DB::transaction(function () {
            $c = Command::where('status', 'pending')->orderBy('id')->lockForUpdate()->first();
            $c?->update(['status' => 'claimed', 'claimed_at' => now()]);

            return $c;
        });

        return response()->json(['command' => $command ? $command->only(['id', 'type', 'params']) : null]);
    }

    public function finishCommand(Request $request, Command $command): JsonResponse
    {
        $data = $request->validate(['status' => ['required', 'in:done,failed'], 'result' => ['nullable', 'array']]);
        $command->update(['status' => $data['status'], 'result' => $data['result'] ?? null, 'finished_at' => now()]);

        return response()->json(['ok' => true]);
    }

    private function runId(Request $request): ?int
    {
        $uuid = $request->input('run_uuid');

        return $uuid ? Run::where('uuid', $uuid)->value('id') : null;
    }
}
