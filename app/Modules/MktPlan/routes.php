<?php

use App\Modules\MktPlan\Http\Controllers\Admin\ConfigController;
use App\Modules\MktPlan\Http\Controllers\BriefController;
use App\Modules\MktPlan\Http\Controllers\BriefInviteController;
use App\Modules\MktPlan\Http\Controllers\CalendarController;
use App\Modules\MktPlan\Http\Controllers\CampaignController;
use App\Modules\MktPlan\Http\Controllers\ExportController;
use App\Modules\MktPlan\Http\Controllers\OverviewController;
use App\Modules\MktPlan\Http\Controllers\PersonaController;
use App\Modules\MktPlan\Http\Controllers\PlanController;
use App\Modules\MktPlan\Http\Controllers\PostController;
use App\Modules\MktPlan\Http\Controllers\ReviewController;
use App\Modules\MktPlan\Http\Middleware\EnsureMktPlanPackage;
use Illuminate\Support\Facades\Route;

// Khu vực công ty: công ty phải bật gói "Plan Marketing" (Công ty → sửa → Gói đang dùng).
Route::middleware(['web', 'auth', 'company', EnsureMktPlanPackage::class])->prefix('plan-marketing')->name('mktplan.')->group(function () {

    // ---- Khách và Quản lý đều xem được (khách chỉ thấy kế hoạch đã gửi; kiểm tra trong controller) ----
    Route::get('plans', [PlanController::class, 'index'])->name('plans.index');
    Route::get('plans/{plan}', [PlanController::class, 'show'])->name('plans.show');
    Route::get('plans/{plan}/campaigns', [CampaignController::class, 'index'])->name('plans.campaigns');
    Route::get('plans/{plan}/calendar', [CalendarController::class, 'show'])->name('plans.calendar');
    Route::get('plans/{plan}/calendar.csv', [CalendarController::class, 'csv'])->name('plans.calendar.csv');
    Route::get('plans/{plan}/posts/{post}', [PostController::class, 'show'])->name('posts.show');
    Route::get('plans/{plan}/budget', [PlanController::class, 'budget'])->name('plans.budget');
    Route::get('plans/{plan}/review', [ReviewController::class, 'index'])->name('plans.review');
    Route::get('plans/{plan}/export/{format}', ExportController::class)->whereIn('format', ['document', 'slides'])->name('plans.export');
    // Duyệt và góp ý
    Route::post('plans/{plan}/approve', [ReviewController::class, 'approve'])->name('plans.approve');
    Route::post('plans/{plan}/decide', [ReviewController::class, 'decide'])->middleware('throttle:60,1')->name('plans.decide');
    Route::post('plans/{plan}/comments', [ReviewController::class, 'comment'])->middleware('throttle:60,1')->name('plans.comments.store');

    // ---- Chỉ Quản trị / Quản lý ----
    Route::middleware('staff')->group(function () {
        Route::get('/', OverviewController::class)->name('overview');

        Route::get('brief', [BriefController::class, 'edit'])->name('brief.edit');
        Route::put('brief', [BriefController::class, 'update'])->name('brief.update');
        Route::post('brief/suggest', [BriefController::class, 'suggest'])->middleware('throttle:10,1')->name('brief.suggest');
        Route::post('brief/invites', [BriefInviteController::class, 'store'])->middleware('throttle:20,1')->name('invites.store');
        Route::post('brief/invites/{invite:id}/merged', [BriefInviteController::class, 'merged'])->name('invites.merged');
        Route::delete('brief/invites/{invite:id}', [BriefInviteController::class, 'destroy'])->name('invites.destroy');

        Route::get('personas/create', [PersonaController::class, 'create'])->name('personas.create');
        Route::post('personas', [PersonaController::class, 'store'])->name('personas.store');
        Route::get('personas/{persona}', [PersonaController::class, 'edit'])->name('personas.edit');
        Route::put('personas/{persona}', [PersonaController::class, 'update'])->name('personas.update');
        Route::delete('personas/{persona}', [PersonaController::class, 'destroy'])->name('personas.destroy');

        Route::get('plans-new', [PlanController::class, 'create'])->name('plans.create');
        Route::post('plans', [PlanController::class, 'store'])->name('plans.store');
        Route::put('plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
        Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
        Route::post('plans/{plan}/steps/{step}', [PlanController::class, 'step'])->middleware('throttle:30,1')->name('plans.step');
        Route::post('plans/{plan}/regenerate', [PlanController::class, 'regenerate'])->name('plans.regenerate');
        Route::put('plans/{plan}/sections', [PlanController::class, 'sections'])->name('plans.sections');
        Route::put('plans/{plan}/kpis', [PlanController::class, 'kpis'])->name('plans.kpis');
        Route::post('plans/{plan}/send', [ReviewController::class, 'send'])->name('plans.send');
        Route::post('plans/{plan}/reopen', [ReviewController::class, 'reopen'])->name('plans.reopen');
        Route::post('plans/{plan}/comments/{comment}/resolve', [ReviewController::class, 'resolve'])->name('comments.resolve');

        Route::post('plans/{plan}/campaigns', [CampaignController::class, 'store'])->name('campaigns.store');
        Route::put('plans/{plan}/campaigns/{campaign}', [CampaignController::class, 'update'])->name('campaigns.update');
        Route::delete('plans/{plan}/campaigns/{campaign}', [CampaignController::class, 'destroy'])->name('campaigns.destroy');

        Route::put('plans/{plan}/cadence', [CalendarController::class, 'cadence'])->name('plans.cadence');
        Route::post('plans/{plan}/calendar/build', [CalendarController::class, 'build'])->middleware('throttle:20,1')->name('calendar.build');
        Route::post('plans/{plan}/calendar/draft', [CalendarController::class, 'draft'])->middleware('throttle:60,1')->name('calendar.draft');
        Route::post('plans/{plan}/posts', [PostController::class, 'store'])->name('posts.store');
        Route::put('plans/{plan}/posts/{post}', [PostController::class, 'update'])->name('posts.update');
        Route::delete('plans/{plan}/posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
        Route::post('plans/{plan}/posts/{post}/rewrite', [PostController::class, 'rewrite'])->middleware('throttle:30,1')->name('posts.rewrite');
        Route::post('plans/{plan}/posts/{post}/versions/{version}/restore', [PostController::class, 'restore'])->name('posts.restore');
    });
});

// Link brief công khai cho khách (không cần đăng nhập)
Route::middleware(['web', 'throttle:30,1'])->group(function () {
    Route::get('brief/{invite}', [BriefInviteController::class, 'show'])->name('mktplan.invite.show');
    Route::post('brief/{invite}', [BriefInviteController::class, 'submit'])->name('mktplan.invite.submit');
});

// Cấu hình chung (mọi công ty): model AI, trần chi phí, bảng đơn giá, benchmark quảng cáo. Chỉ Quản trị.
Route::middleware(['web', 'auth', 'staff:admin'])->prefix('admin/plan-marketing')->name('mktplan.admin.')->group(function () {
    Route::get('/', [ConfigController::class, 'edit'])->name('config');
    Route::put('ai', [ConfigController::class, 'updateAi'])->name('ai.update');
    Route::put('rates', [ConfigController::class, 'updateRates'])->name('rates.update');
    Route::put('benchmarks', [ConfigController::class, 'updateBenchmarks'])->name('benchmarks.update');
});
