<?php

use App\Modules\Progress\Http\Controllers\ReportController;
use App\Modules\Progress\Http\Controllers\SetupController;
use App\Modules\Progress\Http\Middleware\EnsureProgressPackage;
use Illuminate\Support\Facades\Route;

// Gói "Quản lý tiến độ": công ty phải được bật gói (Quản trị → Công ty → Gói đang dùng)
Route::middleware(['web', 'auth', 'company', EnsureProgressPackage::class])->group(function () {
    Route::get('progress', [ReportController::class, 'index'])->name('progress.report');
    Route::get('progress/tasks', [ReportController::class, 'tasks'])->name('progress.tasks');

    // Cập nhật dữ liệu + cấu hình nguồn: chỉ admin/manager
    Route::post('progress/refresh', [ReportController::class, 'refresh'])->middleware(['staff', 'throttle:6,1'])->name('progress.refresh');
    Route::middleware('staff')->prefix('progress/setup')->name('progress.setup.')->group(function () {
        Route::get('/', [SetupController::class, 'index'])->name('index');
        Route::post('check', [SetupController::class, 'check'])->name('check');
        Route::post('files/{source}/import', [SetupController::class, 'import'])->name('import');
        Route::post('files/{source}/settings', [SetupController::class, 'settings'])->name('settings');
        Route::delete('files/{source}', [SetupController::class, 'destroy'])->name('destroy');
        Route::post('sheets/{sheet}/toggle', [SetupController::class, 'toggleSheet'])->name('sheets.toggle');
        Route::get('sheets/{sheet}/preview', [SetupController::class, 'preview'])->name('sheets.preview');
        Route::put('mappings/{mapping}', [SetupController::class, 'saveMapping'])->name('mappings.update');
    });
});
