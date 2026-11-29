<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Widget;
use App\Support\Bucketizer;
use App\Support\DateRange;
use App\Widgets\Detail\ExcelExport;
use App\Widgets\WidgetRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WidgetController extends Controller
{
    public function store(Request $request, Company $company)
    {
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(WidgetRegistry::all()))]]);
        $def = WidgetRegistry::get($data['type']);
        $dashboard = $company->getOrCreateDashboard();

        // Thêm vào cuối dashboard
        $y = (int) $dashboard->widgets()->selectRaw('MAX(y + h) as bottom')->value('bottom');
        $widget = $dashboard->widgets()->create([
            'type' => $data['type'], 'x' => 0, 'y' => $y, 'w' => $def['w'], 'h' => $def['h'],
        ]);

        $source = $def['provider'] ? $company->source($def['provider']) : null;

        return response()->json([
            'widget' => DashboardController::widgetPayload($widget),
            // Cho frontend biết nguồn đã sẵn sàng chưa để hiện thông báo phù hợp
            'source' => $def['provider'] ? [
                'ready' => (bool) $source?->isReady(),
                'status' => $source?->status->label() ?? 'Chưa kết nối',
            ] : null,
        ], 201);
    }

    public function layout(Request $request, Company $company)
    {
        $items = $request->validate([
            'items' => ['required', 'array', 'max:100'],
            'items.*.id' => ['required', 'integer'],
            'items.*.x' => ['required', 'integer', 'min:0', 'max:11'],
            'items.*.y' => ['required', 'integer', 'min:0', 'max:1000'],
            'items.*.w' => ['required', 'integer', 'min:1', 'max:12'],
            'items.*.h' => ['required', 'integer', 'min:1', 'max:20'],
        ])['items'];

        $dashboard = $company->getOrCreateDashboard();
        $widgets = $dashboard->widgets()->get()->keyBy('id');
        foreach ($items as $item) {
            $widgets->get($item['id'])?->update(collect($item)->only(['x', 'y', 'w', 'h'])->all());
        }

        return response()->noContent();
    }

    public function data(Request $request, Company $company, Widget $widget)
    {
        $this->authorizeWidget($company, $widget);
        if ($blocked = $this->notReady($request, $company, $widget)) {
            return $blocked;
        }
        $def = $widget->definition();
        $range = DateRange::fromRequest($request);

        return response()->json([
            'state' => 'ok',
            'range' => ['from' => $range->fromString(), 'to' => $range->toString(), 'label' => $range->label(), 'group' => $range->group],
            'lastSynced' => $def['provider'] ? $company->source($def['provider'])?->last_synced_at?->diffForHumans() : null,
            'data' => $this->chartPayload($company, $widget, $range),
        ]);
    }

    /** Trang chi tiết: biểu đồ + toàn bộ dữ liệu dạng bảng + xuất Excel. */
    public function show(Request $request, Company $company, Widget $widget)
    {
        $this->authorizeWidget($company, $widget);
        abort_unless($widget->definition(), 404);
        $range = DateRange::fromRequest($request);
        $preset = $request->get('range', '1m');

        return view('widgets.show', [
            'company' => $company,
            'widget' => DashboardController::widgetPayload($widget),
            'range' => $range,
            'preset' => $preset === 'custom' || isset(DateRange::PRESETS[$preset]) ? $preset : '1m',
        ]);
    }

    /** JSON cho trang chi tiết: dữ liệu biểu đồ + các bảng. */
    public function detail(Request $request, Company $company, Widget $widget)
    {
        $this->authorizeWidget($company, $widget);
        if ($blocked = $this->notReady($request, $company, $widget)) {
            return $blocked;
        }
        $range = DateRange::fromRequest($request);

        return response()->json([
            'state' => 'ok',
            'range' => ['from' => $range->fromString(), 'to' => $range->toString(), 'label' => $range->label(), 'group' => $range->group],
            'data' => $this->chartPayload($company, $widget, $range, true),
            'tables' => $this->tables($company, $widget, $range),
        ]);
    }

    /** Tải toàn bộ dữ liệu của widget ra file Excel (.xlsx). */
    public function export(Request $request, Company $company, Widget $widget)
    {
        $this->authorizeWidget($company, $widget);
        abort_if($this->notReady($request, $company, $widget), 409, 'Nguồn dữ liệu của widget này chưa sẵn sàng.');
        @set_time_limit(120);

        $range = DateRange::fromRequest($request);
        $def = $widget->definition();
        $groupLabel = ['day' => 'theo ngày', 'week' => 'theo tuần', 'month' => 'theo tháng'][$range->group];
        $path = tempnam(sys_get_temp_dir(), 'limar').'.xlsx';

        ExcelExport::write($this->tables($company, $widget, $range), $path, [
            "{$company->name} · {$def['title']}",
            "Khoảng thời gian: {$range->label()} ({$groupLabel})",
            'Xuất lúc '.now()->format('d/m/Y H:i').' từ LicorMarketing',
        ]);

        $filename = Str::slug($company->name.' '.$def['title']).'-'.$range->fromString().'_'.$range->toString().'.xlsx';

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function chartPayload(Company $company, Widget $widget, DateRange $range, bool $detail = false): array
    {
        $version = $company->dataSources->max('last_synced_at')?->timestamp ?? 0;
        $annVersion = $company->annotations()->max('updated_at');
        $key = implode(':', [$detail ? 'wc' : 'w', $widget->id, $widget->type, $range->fromString(), $range->toString(), $range->compare, $range->group, $version, md5((string) $annVersion)]);

        return Cache::remember($key, now()->addMinutes(30), function () use ($company, $widget, $range, $detail) {
            $type = WidgetRegistry::make($widget->type);
            $settings = $widget->settings ?? [];

            return Bucketizer::apply(
                $detail ? $type->detailChart($company, $range, $settings) : $type->data($company, $range, $settings),
                $range->group,
            );
        });
    }

    private function tables(Company $company, Widget $widget, DateRange $range): array
    {
        $version = $company->dataSources->max('last_synced_at')?->timestamp ?? 0;
        $key = implode(':', ['wd', $widget->id, $widget->type, $range->fromString(), $range->toString(), $range->compare, $range->group, $version]);

        return Cache::remember($key, now()->addMinutes(30), fn () => WidgetRegistry::make($widget->type)->detail($company, $range, $widget->settings ?? []));
    }

    /** Trả về JSON "chưa kết nối" nếu nguồn dữ liệu của widget chưa sẵn sàng, ngược lại null. */
    private function notReady(Request $request, Company $company, Widget $widget)
    {
        $def = $widget->definition();
        abort_unless($def, 404);
        if (! $def['provider']) {
            return null;
        }
        $source = $company->source($def['provider']);
        if ($source?->isReady()) {
            return null;
        }

        return response()->json([
            'state' => 'not_connected',
            'provider' => $def['provider']->value,
            'providerLabel' => $def['provider']->label(),
            'status' => $source?->status->label() ?? 'Chưa kết nối',
            'message' => $source?->last_error,
            'connectUrl' => $request->user()->isStaff() ? route('sources.index').'#'.$def['provider']->value : null,
        ]);
    }

    public function destroy(Company $company, Widget $widget)
    {
        $this->authorizeWidget($company, $widget);
        $widget->delete();

        return response()->noContent();
    }

    public function reset(Company $company)
    {
        $dashboard = $company->getOrCreateDashboard();
        $dashboard->widgets()->delete();
        $dashboard->seedDefaultWidgets();

        return redirect()->route('dashboard')->with('status', 'Đã khôi phục bố cục mặc định.');
    }

    private function authorizeWidget(Company $company, Widget $widget): void
    {
        abort_unless($widget->dashboard->company_id === $company->id, 404);
    }
}
