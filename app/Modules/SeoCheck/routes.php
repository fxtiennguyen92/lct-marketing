<?php

use App\Modules\SeoCheck\Http\Controllers\AiConfigController;
use App\Modules\SeoCheck\Http\Controllers\LegacyRedirectController;
use App\Modules\SeoCheck\Http\Controllers\PublicCheckController;
use App\Modules\SeoCheck\Http\Controllers\RobotsController;
use App\Modules\SeoCheck\Http\Controllers\StaffCheckController;
use Illuminate\Support\Facades\Route;

// robots.txt theo từng tên miền (thay cho file tĩnh public/robots.txt). Luôn bật, kể cả khi tắt module.
Route::get('robots.txt', RobotsController::class)->name('robots');

if (! config('seocheck.enabled')) {
    return;
}

Route::middleware('web')->group(function () {
    // Tên miền công khai: chỉ các route này chạy được (xem IsolateCheckSeoHost)
    Route::domain(config('seocheck.public_domain'))->name('seocheck.public.')->group(function () {
        Route::get('/', [PublicCheckController::class, 'home'])->name('home');
        Route::post('checks', [PublicCheckController::class, 'store'])->middleware('throttle:seocheck')->name('store');
        Route::post('checks/{check}/steps/{step}', [PublicCheckController::class, 'step'])->middleware('throttle:120,1')->name('step');
        Route::get('r/{check}', [PublicCheckController::class, 'show'])->name('show');
        Route::get('tieu-chi', [PublicCheckController::class, 'criteria'])->name('criteria');
        Route::get('sitemap.xml', [PublicCheckController::class, 'sitemap'])->name('sitemap');
    });

    // Đường dẫn cũ trên tên miền marketing → 301 về tên miền công khai
    Route::get(config('seocheck.legacy_path').'/{path?}', LegacyRedirectController::class)->where('path', '.*')->name('seocheck.legacy');

    // Tên miền marketing, chỉ Quản trị và Quản lý: kết quả kỹ thuật + phần AI (Gemini)
    Route::middleware(['auth', 'staff'])->prefix('seo-check')->name('seocheck.staff.')->controller(StaffCheckController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
        Route::get('{check}', 'show')->name('show');
        Route::post('{check}/steps/{step}', 'step')->name('step');
        Route::post('{check}/ai/content/{index}', 'content')->whereNumber('index')->middleware('throttle:30,1')->name('content');
        Route::post('{check}/ai/questions', 'questions')->middleware('throttle:30,1')->name('questions');
        // {step} = "<số thứ tự câu hỏi>-<lần hỏi>", ví dụ 0-2
        Route::post('{check}/ai/visibility/{step}', 'visibility')->where('step', '\d+-\d+')->middleware('throttle:90,1')->name('visibility');
    });

    // Cấu hình AI: chỉ quản trị viên
    Route::middleware(['auth', 'staff:admin'])->prefix('admin/seo-check')->name('seocheck.admin.')->controller(AiConfigController::class)->group(function () {
        Route::get('/', 'edit')->name('config');
        Route::post('/', 'update')->name('config.update');
    });
});
