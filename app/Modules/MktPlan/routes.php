<?php

use App\Modules\MktPlan\Http\Controllers\Admin\ConfigController;
use App\Modules\MktPlan\Http\Controllers\BriefController;
use App\Modules\MktPlan\Http\Controllers\OverviewController;
use App\Modules\MktPlan\Http\Controllers\PersonaController;
use App\Modules\MktPlan\Http\Middleware\EnsureMktPlanPackage;
use Illuminate\Support\Facades\Route;

// Khu vực công ty: công ty phải bật gói "Plan Marketing" (Công ty → sửa → Gói đang dùng).
// Giai đoạn 1 chỉ Quản trị/Quản lý; trang khách duyệt làm ở giai đoạn sau.
Route::middleware(['web', 'auth', 'company', 'staff', EnsureMktPlanPackage::class])->prefix('plan-marketing')->name('mktplan.')->group(function () {
    Route::get('/', OverviewController::class)->name('overview');

    Route::get('brief', [BriefController::class, 'edit'])->name('brief.edit');
    Route::put('brief', [BriefController::class, 'update'])->name('brief.update');

    Route::get('personas/create', [PersonaController::class, 'create'])->name('personas.create');
    Route::post('personas', [PersonaController::class, 'store'])->name('personas.store');
    Route::get('personas/{persona}', [PersonaController::class, 'edit'])->name('personas.edit');
    Route::put('personas/{persona}', [PersonaController::class, 'update'])->name('personas.update');
    Route::delete('personas/{persona}', [PersonaController::class, 'destroy'])->name('personas.destroy');
});

// Cấu hình chung (mọi công ty): model AI, trần chi phí, bảng đơn giá, benchmark quảng cáo. Chỉ Quản trị.
Route::middleware(['web', 'auth', 'staff:admin'])->prefix('admin/plan-marketing')->name('mktplan.admin.')->group(function () {
    Route::get('/', [ConfigController::class, 'edit'])->name('config');
    Route::put('ai', [ConfigController::class, 'updateAi'])->name('ai.update');
    Route::put('rates', [ConfigController::class, 'updateRates'])->name('rates.update');
    Route::put('benchmarks', [ConfigController::class, 'updateBenchmarks'])->name('benchmarks.update');
});
