<?php

namespace App\Modules\Radar\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Radar\Models\AiCall;
use App\Modules\Radar\Models\Command;
use App\Modules\Radar\Models\CompanyModule;
use App\Modules\Radar\Models\Idea;
use App\Modules\Radar\Models\Industry;
use App\Modules\Radar\Models\Plan;
use App\Modules\Radar\Models\RawItem;
use App\Modules\Radar\Models\Run;
use App\Modules\Radar\Models\Score;
use App\Modules\Radar\Models\Trend;
use App\Modules\Radar\Support\Csv;
use App\Modules\Radar\Support\Health;
use App\Modules\Radar\Support\RadarAccess;
use App\Modules\Radar\Support\Series;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Các trang xem dữ liệu của khu vực vận hành Radar (chỉ đọc, trừ ẩn/ghim trend). */
class DataController extends Controller
{
    public function overview()
    {
        $since = now()->subDays(7)->toDateString();

        return view('radar::admin.overview', [
            'health' => Health::status(),
            'runs' => Run::withCount('steps')->latest('started_at')->limit(8)->get(),
            'rawStats' => RawItem::select('source', 'kind', DB::raw('count(*) as total'), DB::raw('max(collected_at) as last_at'))
                ->groupBy('source', 'kind')->get()->groupBy('source'),
            'rawWeek' => RawItem::where('collected_date', '>=', $since)->select('source', DB::raw('count(*) as total'))->groupBy('source')->pluck('total', 'source'),
            'stages' => Trend::where('is_hidden', false)->select('stage', DB::raw('count(*) as total'))->groupBy('stage')->pluck('total', 'stage'),
            'companyCount' => CompanyModule::where('module', RadarAccess::MODULE)->count(),
            'commands' => Command::with('requester:id,name')->latest('id')->limit(5)->get(),
            'monthCost' => AiCall::where('called_at', '>=', now()->startOfMonth())->sum('cost_usd'),
            'monthCalls' => AiCall::where('called_at', '>=', now()->startOfMonth())->count(),
        ]);
    }

    public function raw(Request $request, string $source)
    {
        $def = config("radar.sources.{$source}", ['label' => $source, 'kinds' => []]);
        $kinds = collect(array_keys($def['kinds'] ?? []))
            ->merge(RawItem::where('source', $source)->distinct()->pluck('kind'))->unique()->values();
        $kind = $request->input('kind', $kinds->first());
        $columns = $def['kinds'][$kind]['columns'] ?? [];

        $items = $this->rawQuery($request, $source, $kind)->paginate(50)->withQueryString();

        return view('radar::admin.raw', [
            'source' => $source,
            'def' => $def,
            'kinds' => $kinds,
            'kind' => $kind,
            'columns' => $columns,
            'hasSeries' => isset($def['kinds'][$kind]['series']),
            'items' => $items,
            'industries' => Industry::orderBy('name')->get(['id', 'name']),
            'companies' => Company::orderBy('name')->get(['id', 'name']),
            'filters' => $this->rawFilters($request),
        ]);
    }

    public function rawExport(Request $request, string $source)
    {
        $kind = (string) $request->input('kind');
        $columns = config("radar.sources.{$source}.kinds.{$kind}.columns", []);
        $items = $this->rawQuery($request, $source, $kind)->limit(20000)->cursor();

        return Csv::download("radar-{$source}-{$kind}-".now()->format('Ymd-His').'.csv',
            array_merge(['Thu lúc', 'Khoá', 'Tiêu đề', 'Chỉ số', 'Ngành'], array_keys($columns), ['payload']),
            (function () use ($items, $columns) {
                foreach ($items as $i) {
                    yield array_merge(
                        [$i->collected_at?->format('Y-m-d H:i'), $i->external_key, $i->title, $i->metric, $i->industry?->name],
                        array_map(fn ($path) => $i->field($path), array_values($columns)),
                        [json_encode($i->payload, JSON_UNESCAPED_UNICODE)],
                    );
                }
            })());
    }

    public function rawItem(RawItem $item)
    {
        $seriesPath = config("radar.sources.{$item->source}.kinds.{$item->kind}.series");

        // Cùng khoá ở các ngày khác → xem bản ghi này thay đổi thế nào theo thời gian
        $history = RawItem::where('source', $item->source)->where('kind', $item->kind)->where('external_key', $item->external_key)
            ->orderBy('collected_date')->get(['id', 'collected_date', 'metric']);

        return view('radar::admin.raw-item', [
            'item' => $item,
            'series' => $seriesPath ? Series::fromPayload(Arr::get($item->payload, $seriesPath)) : [],
            'history' => $history,
            'trends' => Trend::whereHas('rawItems', fn ($q) => $q->whereKey($item->id))->get(),
        ]);
    }

    public function trends(Request $request)
    {
        $trends = $this->trendQuery($request)->paginate(50)->withQueryString();
        $trends->getCollection()->load('industry:id,name');

        return view('radar::admin.trends', [
            'trends' => $trends,
            'industries' => Industry::orderBy('name')->get(['id', 'name']),
            'kinds' => Trend::distinct()->pluck('kind'),
            'filters' => $request->only(['industry_id', 'kind', 'stage', 'q', 'hidden', 'sort']),
        ]);
    }

    public function trendsExport(Request $request)
    {
        $rows = $this->trendQuery($request)->with('industry:id,name')->limit(20000)->cursor();

        return Csv::download('radar-trends-'.now()->format('Ymd-His').'.csv',
            ['Khoá', 'Tên', 'Loại', 'Ngành', 'Chủ đề', 'Giai đoạn', 'Tốc độ tăng', 'Giá trị gần nhất', 'Hạn đăng', 'Nguồn', 'Thấy lần đầu', 'Thấy lần cuối', 'Ẩn', 'Ghim'],
            (function () use ($rows) {
                foreach ($rows as $t) {
                    yield [$t->key, $t->label, $t->kind, $t->industry?->name, $t->topic, $t->stageLabel(), $t->velocity, $t->latest_value,
                        $t->post_before?->toDateString(), implode(', ', $t->sources ?? []), $t->first_seen_at?->format('Y-m-d H:i'),
                        $t->last_seen_at?->format('Y-m-d H:i'), $t->is_hidden ? 1 : 0, $t->is_pinned ? 1 : 0];
                }
            })());
    }

    public function trend(Trend $trend)
    {
        $trend->load(['industry', 'points', 'scores.company:id,name']);

        return view('radar::admin.trend', [
            'trend' => $trend,
            'series' => $trend->points->map(fn ($p) => ['date' => $p->date->toDateString(), 'value' => $p->value])->all(),
            'rawItems' => $trend->rawItems()->orderByDesc('collected_at')->limit(100)->get(),
            'ideas' => Idea::where('trend_id', $trend->id)->with('company:id,name')->latest()->limit(30)->get(),
        ]);
    }

    public function trendUpdate(Request $request, Trend $trend)
    {
        $data = $request->validate(['is_hidden' => ['sometimes', 'boolean'], 'is_pinned' => ['sometimes', 'boolean'], 'admin_note' => ['sometimes', 'nullable', 'string', 'max:2000']]);
        $trend->update($data);

        return $request->wantsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Đã cập nhật trend.');
    }

    public function scores(Request $request)
    {
        $companies = $this->radarCompanies();
        $companyId = (int) $request->input('company_id', $companies->first()?->id);
        $query = Score::with('trend.industry:id,name')->where('company_id', $companyId);
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if (! $request->boolean('all')) {
            $query->where('rule_pass', true);
        }

        return view('radar::admin.scores', [
            'companies' => $companies,
            'companyId' => $companyId,
            'scores' => $query->orderByDesc('final_score')->orderByDesc('base_score')->paginate(50)->withQueryString(),
            'filters' => $request->only(['status', 'all']),
        ]);
    }

    public function ideas(Request $request)
    {
        $companies = $this->radarCompanies();
        $query = Idea::with(['trend:id,label,stage', 'company:id,name'])->latest();
        foreach (['company_id', 'status', 'origin'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->input($f));
            }
        }

        return view('radar::admin.ideas', [
            'companies' => $companies,
            'ideas' => $query->paginate(30)->withQueryString(),
            'filters' => $request->only(['company_id', 'status', 'origin']),
        ]);
    }

    public function plans()
    {
        return view('radar::admin.plans', [
            'plans' => Plan::with('company:id,name')->withCount('ideas')->orderByDesc('month')->orderBy('company_id')->paginate(50),
        ]);
    }

    public function plan(Plan $plan)
    {
        return view('radar::admin.plan', [
            'plan' => $plan->load('company'),
            'days' => collect($plan->items ?? [])->sortBy('date')->groupBy('date'),
        ]);
    }

    public function runs()
    {
        $runs = Run::withCount('steps')->withSum('steps as records', 'records')
            ->withSum('aiCalls as cost', 'cost_usd')->withCount('aiCalls')->latest('started_at')->paginate(30);

        return view('radar::admin.runs', ['runs' => $runs]);
    }

    public function run(Run $run)
    {
        return view('radar::admin.run', [
            'run' => $run->load('steps'),
            'calls' => $run->aiCalls()->with('company:id,name')->orderBy('called_at')->get(),
            'rawCounts' => RawItem::where('run_id', $run->id)->select('source', 'kind', DB::raw('count(*) as total'))->groupBy('source', 'kind')->get(),
        ]);
    }

    public function aiCalls(Request $request)
    {
        $month = $request->input('month', now()->format('Y-m'));
        $start = CarbonImmutable::createFromFormat('Y-m-d', $month.'-01')->startOfDay();
        $base = AiCall::whereBetween('called_at', [$start, $start->endOfMonth()]);
        foreach (['purpose', 'model', 'origin', 'company_id', 'status'] as $f) {
            if ($request->filled($f)) {
                $base->where($f, $request->input($f));
            }
        }
        $sum = fn ($group) => (clone $base)->select($group, DB::raw('count(*) as calls'), DB::raw('sum(input_tokens) as input_tokens'),
            DB::raw('sum(output_tokens) as output_tokens'), DB::raw('sum(cost_usd) as cost'))->groupBy($group)->get();

        return view('radar::admin.ai-calls', [
            'month' => $month,
            'calls' => (clone $base)->with('company:id,name')->latest('called_at')->paginate(50)->withQueryString(),
            'byPurpose' => $sum('purpose'),
            'byModel' => $sum('model'),
            'byCompany' => $sum('company_id'),
            'companyNames' => Company::pluck('name', 'id'),
            'totals' => (clone $base)->selectRaw('count(*) as calls, sum(input_tokens) as input_tokens, sum(output_tokens) as output_tokens, sum(cost_usd) as cost')->first(),
            'filters' => $request->only(['purpose', 'model', 'origin', 'company_id', 'status']),
            'purposes' => AiCall::distinct()->pluck('purpose'),
            'models' => AiCall::distinct()->pluck('model'),
        ]);
    }

    public function aiCall(AiCall $call)
    {
        return view('radar::admin.ai-call', ['call' => $call->load('company:id,name', 'run:id,uuid,started_at')]);
    }

    private function rawFilters(Request $request): array
    {
        return [
            'from' => $request->input('from', now()->subDays(6)->toDateString()),
            'to' => $request->input('to', now()->toDateString()),
            'q' => $request->input('q'),
            'industry_id' => $request->input('industry_id'),
            'company_id' => $request->input('company_id'),
            'sort' => $request->input('sort', 'recent'),
            'latest' => $request->boolean('latest', true),
        ];
    }

    private function rawQuery(Request $request, string $source, ?string $kind)
    {
        $f = $this->rawFilters($request);
        $query = RawItem::with('industry:id,name')->where('source', $source)
            ->when($kind, fn ($q) => $q->where('kind', $kind))
            ->where('collected_date', '>=', $f['from'])->where('collected_date', '<=', $f['to'].' 23:59:59')
            ->when($f['q'], fn ($q, $s) => $q->where(fn ($w) => $w->where('title', 'like', "%{$s}%")->orWhere('external_key', 'like', "%{$s}%")))
            ->when($f['industry_id'], fn ($q, $id) => $q->where('industry_id', $id))
            ->when($f['company_id'], fn ($q, $id) => $q->where('company_id', $id));

        // Mặc định mỗi khoá chỉ hiện bản mới nhất trong khoảng ngày đã chọn
        if ($f['latest']) {
            $latest = RawItem::selectRaw('max(id)')->where('source', $source)->when($kind, fn ($q) => $q->where('kind', $kind))
                ->where('collected_date', '>=', $f['from'])->where('collected_date', '<=', $f['to'].' 23:59:59')->groupBy('external_key');
            $query->whereIn('id', $latest);
        }

        return match ($f['sort']) {
            'metric' => $query->orderByDesc('metric')->orderByDesc('id'),
            'title' => $query->orderBy('title'),
            default => $query->orderByDesc('collected_at')->orderByDesc('id'),
        };
    }

    private function trendQuery(Request $request)
    {
        $query = Trend::query()
            ->when($request->input('industry_id'), fn ($q, $id) => $id === 'none' ? $q->whereNull('industry_id') : $q->where('industry_id', $id))
            ->when($request->input('kind'), fn ($q, $k) => $q->where('kind', $k))
            ->when($request->input('stage'), fn ($q, $s) => $q->where('stage', $s))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('label', 'like', "%{$s}%")->orWhere('topic', 'like', "%{$s}%")));

        $hidden = $request->input('hidden', 'visible');
        if ($hidden === 'visible') {
            $query->where('is_hidden', false);
        } elseif ($hidden === 'hidden') {
            $query->where('is_hidden', true);
        }

        $query->orderByDesc('is_pinned');

        return match ($request->input('sort', 'velocity')) {
            'recent' => $query->orderByDesc('last_seen_at'),
            'value' => $query->orderByDesc('latest_value'),
            'new' => $query->orderByDesc('first_seen_at'),
            default => $query->orderByRaw('velocity is null')->orderByDesc('velocity'),
        };
    }

    private function radarCompanies()
    {
        $ids = CompanyModule::where('module', RadarAccess::MODULE)->pluck('company_id');

        return Company::whereIn('id', $ids)->orderBy('name')->get(['id', 'name']);
    }
}
