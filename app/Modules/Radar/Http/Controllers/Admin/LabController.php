<?php

namespace App\Modules\Radar\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Radar\Models\Command;
use App\Modules\Radar\Models\Industry;
use App\Modules\Radar\Models\Trend;
use App\Modules\Radar\Support\AiClient;
use App\Modules\Radar\Support\Prompts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Thử nghiệm: chọn ngành + hồ sơ giả định → chấm điểm các trend đang có và tạo thử ý tưởng,
 * ngay trên web bằng dữ liệu radar đã gửi lên (không cần chờ máy chạy radar).
 * Kèm nút gửi lệnh cho radar (chế độ lắng nghe).
 */
class LabController extends Controller
{
    public function index()
    {
        return view('radar::admin.lab', [
            'industries' => Industry::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'commands' => Command::with('requester:id,name')->latest('id')->limit(20)->get(),
            'hasKey' => AiClient::configured(),
            'collectors' => array_keys(config('radar.sources')),
        ]);
    }

    public function score(Request $request, AiClient $ai): JsonResponse
    {
        $profile = $this->profile($request);
        $trends = Trend::with('industry:id,name')->where('is_hidden', false)
            ->when($request->input('industry_id'), fn ($q, $id) => $q->where(fn ($w) => $w->where('industry_id', $id)->orWhereNull('industry_id')))
            ->where(fn ($q) => $q->whereNull('stage')->orWhere('stage', '!=', 'declining'))
            ->orderByDesc('is_pinned')->orderByRaw('velocity is null')->orderByDesc('velocity')
            ->limit((int) $request->input('limit', 20))->get();

        if ($trends->isEmpty()) {
            return response()->json(['ok' => false, 'message' => 'Chưa có trend nào cho ngành này. Chạy radar trước để có dữ liệu.'], 422);
        }

        @set_time_limit(120);
        try {
            $result = $ai->structured('lab_score', 'fast', Prompts::SYSTEM, Prompts::scorePrompt($profile, $trends), 'cham_diem', Prompts::scoreSchema());
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $byId = $trends->keyBy('id');
        $rows = collect($result['scores'] ?? [])->filter(fn ($s) => isset($byId[$s['trend_id'] ?? 0]))->map(function ($s) use ($byId) {
            $t = $byId[$s['trend_id']];

            return [
                'trend_id' => $t->id,
                'label' => $t->label,
                'kind' => $t->kind,
                'stage' => $t->stageLabel(),
                'velocity' => $t->velocity,
                'relevance' => $s['relevance'],
                'fit' => $s['fit'],
                'score' => round(($s['relevance'] * 0.6 + $s['fit'] * 0.4), 1),
                'risk' => $s['risk'] ?? '',
                'reason' => $s['reason'] ?? '',
            ];
        })->sortByDesc('score')->values();

        return response()->json(['ok' => true, 'rows' => $rows]);
    }

    public function ideas(Request $request, AiClient $ai): JsonResponse
    {
        $request->validate(['trend_id' => ['required', 'exists:radar_trends,id']]);
        $trend = Trend::with('industry')->findOrFail($request->input('trend_id'));

        @set_time_limit(150);
        try {
            $result = $ai->structured('lab_ideas', 'writer', Prompts::SYSTEM, Prompts::ideasPrompt($this->profile($request), $trend, 3, $request->input('extra')), 'y_tuong', Prompts::ideasSchema(), maxTokens: 6000);
        } catch (RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'trend' => $trend->label, 'ideas' => $result['ideas'] ?? []]);
    }

    public function command(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Command::TYPES))],
            'collector' => ['nullable', 'string', 'max:40'],
            'company_id' => ['nullable', 'integer'],
            'force' => ['boolean'],
        ]);
        Command::create([
            'type' => $data['type'],
            'params' => array_filter([
                'collector' => $data['collector'] ?? null,
                'company_id' => $data['company_id'] ?? null,
                'force' => $request->boolean('force') ?: null,
            ]),
            'requested_by' => $request->user()->id,
        ]);

        return back()->with('status', 'Đã gửi lệnh. Radar ở chế độ lắng nghe sẽ nhận trong khoảng 1 phút.');
    }

    private function profile(Request $request): array
    {
        $data = $request->validate([
            'industry_id' => ['nullable', 'exists:radar_industries,id'],
            'niche' => ['nullable', 'string', 'max:255'],
            'products' => ['nullable', 'string', 'max:3000'],
            'usp' => ['nullable', 'string', 'max:2000'],
            'audience' => ['nullable', 'string', 'max:2000'],
            'region' => ['nullable', 'string', 'max:255'],
            'brand_voice' => ['nullable', 'string', 'max:255'],
            'production_capacity' => ['nullable', 'string', 'max:2000'],
        ]);
        $industry = isset($data['industry_id']) ? Industry::find($data['industry_id']) : null;
        unset($data['industry_id']);

        return array_filter(['industry' => $industry?->name] + $data);
    }
}
