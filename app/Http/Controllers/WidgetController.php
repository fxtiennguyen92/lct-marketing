<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Widget;
use App\Support\Bucketizer;
use App\Support\DateRange;
use App\Widgets\WidgetRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
        $def = $widget->definition();
        abort_unless($def, 404);

        if ($def['provider']) {
            $source = $company->source($def['provider']);
            if (! $source?->isReady()) {
                return response()->json([
                    'state' => 'not_connected',
                    'provider' => $def['provider']->value,
                    'providerLabel' => $def['provider']->label(),
                    'status' => $source?->status->label() ?? 'Chưa kết nối',
                    'message' => $source?->last_error,
                    'connectUrl' => $request->user()->isStaff() ? route('sources.index').'#'.$def['provider']->value : null,
                ]);
            }
        }

        $range = DateRange::fromRequest($request);
        $version = $company->dataSources->max('last_synced_at')?->timestamp ?? 0;
        $annVersion = $company->annotations()->max('updated_at');
        $key = implode(':', ['w', $widget->id, $widget->type, $range->fromString(), $range->toString(), $range->compare, $range->group, $version, md5((string) $annVersion)]);

        $payload = Cache::remember($key, now()->addMinutes(30), fn () => Bucketizer::apply(
            WidgetRegistry::make($widget->type)->data($company, $range, $widget->settings ?? []),
            $range->group,
        ));

        return response()->json([
            'state' => 'ok',
            'range' => ['from' => $range->fromString(), 'to' => $range->toString(), 'label' => $range->label(), 'group' => $range->group],
            'lastSynced' => $def['provider'] ? $company->source($def['provider'])?->last_synced_at?->diffForHumans() : null,
            'data' => $payload,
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
