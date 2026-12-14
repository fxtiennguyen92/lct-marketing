<?php

use App\Modules\SeoCheck\Http\Controllers\LegacyRedirectController;
use App\Modules\SeoCheck\Http\Controllers\PublicCheckController;
use App\Modules\SeoCheck\Http\Controllers\RobotsController;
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
        Route::get('sitemap.xml', [PublicCheckController::class, 'sitemap'])->name('sitemap');
    });

    // Đường dẫn cũ trên tên miền marketing → 301 về tên miền công khai
    Route::get(config('seocheck.legacy_path').'/{path?}', LegacyRedirectController::class)->where('path', '.*')->name('seocheck.legacy');
});
