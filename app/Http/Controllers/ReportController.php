<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Support\DateRange;
use Illuminate\Http\Request;

/**
 * Trang báo cáo để xuất PDF: cùng widget với dashboard, xếp 1 cột, có CSS cho bản in.
 * Người dùng chọn widget ở dashboard → mở trang này → trình duyệt "Lưu thành PDF".
 */
class ReportController extends Controller
{
    public function show(Request $request, Company $company)
    {
        $dashboard = $company->getOrCreateDashboard()->load('widgets');
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('widgets', ''))));

        $widgets = $dashboard->widgets
            ->when($ids, fn ($c) => $c->whereIn('id', $ids))
            ->map(fn ($w) => DashboardController::widgetPayload($w))
            ->filter()->values();

        return view('report.show', [
            'company' => $company,
            'widgets' => $widgets,
            'range' => DateRange::fromRequest($request),
            'theme' => $request->query('theme') === 'dark' ? 'dark' : 'light',
            'autoPrint' => $request->boolean('print'),
        ]);
    }
}
