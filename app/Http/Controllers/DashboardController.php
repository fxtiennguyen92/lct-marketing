<?php

namespace App\Http\Controllers;

use App\Enums\Channel;
use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Widgets\WidgetRegistry;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function show(Request $request, Company $company)
    {
        return $this->render($request, $company, null);
    }

    /** Dashboard của một kênh: chỉ hiện khi kênh đã có nguồn được kết nối. */
    public function channel(Request $request, Company $company, Channel $channel)
    {
        abort_unless($channel->isConnected($company), 404);

        return $this->render($request, $company, $channel);
    }

    private function render(Request $request, Company $company, ?Channel $channel)
    {
        $dashboard = $company->getOrCreateDashboard($channel)->load('widgets');

        return view('dashboard.show', [
            'company' => $company,
            'dashboard' => $dashboard,
            'channel' => $channel,
            'widgets' => $dashboard->widgets->map(fn ($w) => $this->widgetPayload($w))->filter()->values(),
            'catalog' => WidgetRegistry::catalog($channel),
            'sources' => collect(Provider::cases())->mapWithKeys(fn (Provider $p) => [$p->value => [
                'label' => $p->label(),
                'status' => $company->source($p)?->status->value ?? 'missing',
                'ready' => (bool) $company->source($p)?->isReady(),
            ]]),
            'range' => DateRange::fromRequest($request),
            'companies' => $request->user()->accessibleCompanies()->get(['id', 'name']),
        ]);
    }

    public static function widgetPayload($widget): ?array
    {
        $def = $widget->definition();
        if (! $def) {
            return null;
        }

        return [
            'id' => $widget->id,
            'type' => $widget->type,
            'title' => $def['title'],
            'description' => $def['description'],
            'provider' => $def['provider']?->value,
            'x' => $widget->x, 'y' => $widget->y, 'w' => $widget->w, 'h' => $widget->h,
            'minW' => $def['min_w'], 'minH' => $def['min_h'],
            'dataUrl' => route('widgets.data', $widget),
            'showUrl' => route('widgets.show', $widget),
            'deleteUrl' => route('widgets.destroy', $widget),
        ];
    }
}
