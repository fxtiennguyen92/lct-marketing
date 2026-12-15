<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Http\Controllers\Concerns\ResolvesPlan;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Support\CostCalculator;
use Illuminate\Http\Request;

/**
 * Xuất PDF: trang in riêng (khổ A4 dọc cho tài liệu, A4 ngang kiểu slide), trình duyệt "In → Lưu thành PDF".
 * Không dùng thư viện tạo PDF phía server, chữ tiếng Việt và font giữ đúng như trên màn hình.
 */
class ExportController extends Controller
{
    use ResolvesPlan;

    public function __invoke(Request $request, Company $company, Plan $plan, string $format)
    {
        $plan = $this->plan($company, $plan);
        abort_unless(in_array($format, ['document', 'slides'], true), 404);
        $plan->load(['campaigns', 'posts.campaign']);

        return view("mktplan::export.{$format}", [
            'company' => $company,
            'plan' => $plan,
            'cost' => (new CostCalculator)->for($plan),
        ]);
    }
}
