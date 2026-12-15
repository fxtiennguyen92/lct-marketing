<?php

namespace App\Modules\MktPlan\Http\Controllers\Concerns;

use App\Models\Company;
use App\Models\User;
use App\Modules\MktPlan\Models\Plan;

trait ResolvesPlan
{
    /** Kế hoạch phải thuộc công ty đang chọn; khách chỉ xem kế hoạch đã gửi. */
    protected function plan(Company $company, Plan $plan, ?User $user = null): Plan
    {
        abort_unless($plan->company_id === $company->id, 404);
        $user ??= request()->user();
        abort_if(! $user->isStaff() && ! $plan->visibleToClient(), 404);

        return $plan;
    }

    protected function editable(Plan $plan): void
    {
        abort_unless($plan->isEditable(), 422, 'Kế hoạch đã được duyệt. Bấm "Mở lại để sửa" trước khi chỉnh sửa.');
    }
}
