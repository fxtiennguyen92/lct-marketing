<?php

use App\Modules\Radar\Http\Controllers\Admin\ConfigController;
use App\Modules\Radar\Http\Controllers\Admin\DataController;
use App\Modules\Radar\Http\Controllers\Admin\LabController;
use App\Modules\Radar\Http\Controllers\Api\RadarApiController;
use App\Modules\Radar\Http\Controllers\CompanyRadarController;
use App\Modules\Radar\Http\Middleware\EnsureRadarOperator;
use App\Modules\Radar\Http\Middleware\VerifyRadarSignature;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

// API cho chương trình radar: không dùng session/CSRF, xác thực bằng chữ ký HMAC
Route::prefix('radar-api')->name('radar.api.')->middleware([VerifyRadarSignature::class, 'throttle:600,1', SubstituteBindings::class])->group(function () {
    Route::get('config', [RadarApiController::class, 'config'])->name('config');
    Route::post('runs', [RadarApiController::class, 'run'])->name('runs');
    Route::post('raw-items', [RadarApiController::class, 'rawItems'])->name('raw-items');
    Route::post('trends', [RadarApiController::class, 'trends'])->name('trends');
    Route::post('scores', [RadarApiController::class, 'scores'])->name('scores');
    Route::post('ideas', [RadarApiController::class, 'ideas'])->name('ideas');
    Route::post('plans', [RadarApiController::class, 'plans'])->name('plans');
    Route::post('ai-calls', [RadarApiController::class, 'aiCalls'])->name('ai-calls');
    Route::post('commands/next', [RadarApiController::class, 'nextCommand'])->name('commands.next');
    Route::post('commands/{command}/finish', [RadarApiController::class, 'finishCommand'])->name('commands.finish');
});

Route::middleware('web')->group(function () {
    // Khu vực vận hành: chỉ quản trị viên, xem mọi ngành và mọi công ty
    Route::prefix('admin/radar')->name('radar.admin.')->middleware(['auth', EnsureRadarOperator::class])->group(function () {
        Route::get('/', [DataController::class, 'overview'])->name('overview');

        Route::get('raw/{source}', [DataController::class, 'raw'])->name('raw');
        Route::get('raw/{source}/export', [DataController::class, 'rawExport'])->name('raw.export');
        Route::get('raw-items/{item}', [DataController::class, 'rawItem'])->name('raw.item');

        Route::get('trends', [DataController::class, 'trends'])->name('trends');
        Route::get('trends/export', [DataController::class, 'trendsExport'])->name('trends.export');
        Route::get('trends/{trend}', [DataController::class, 'trend'])->name('trends.show');
        Route::patch('trends/{trend}', [DataController::class, 'trendUpdate'])->name('trends.update');

        Route::get('scores', [DataController::class, 'scores'])->name('scores');
        Route::get('ideas', [DataController::class, 'ideas'])->name('ideas');
        Route::get('plans', [DataController::class, 'plans'])->name('plans');
        Route::get('plans/{plan}', [DataController::class, 'plan'])->name('plans.show');

        Route::get('runs', [DataController::class, 'runs'])->name('runs');
        Route::get('runs/{run}', [DataController::class, 'run'])->name('runs.show');
        Route::get('ai-calls', [DataController::class, 'aiCalls'])->name('ai-calls');
        Route::get('ai-calls/{call}', [DataController::class, 'aiCall'])->name('ai-calls.show');

        Route::get('lab', [LabController::class, 'index'])->name('lab');
        Route::post('lab/score', [LabController::class, 'score'])->name('lab.score');
        Route::post('lab/ideas', [LabController::class, 'ideas'])->name('lab.ideas');
        Route::post('commands', [LabController::class, 'command'])->name('commands.store');

        Route::get('config', [ConfigController::class, 'index'])->name('config');
        Route::post('config/settings', [ConfigController::class, 'saveSettings'])->name('config.settings');
        Route::post('industries', [ConfigController::class, 'storeIndustry'])->name('industries.store');
        Route::get('industries/{industry}', [ConfigController::class, 'editIndustry'])->name('industries.edit');
        Route::put('industries/{industry}', [ConfigController::class, 'updateIndustry'])->name('industries.update');
        Route::delete('industries/{industry}', [ConfigController::class, 'destroyIndustry'])->name('industries.destroy');
        Route::post('sources', [ConfigController::class, 'storeSource'])->name('sources.store');
        Route::patch('sources/{source}', [ConfigController::class, 'toggleSource'])->name('sources.toggle');
        Route::delete('sources/{source}', [ConfigController::class, 'destroySource'])->name('sources.destroy');
        Route::get('companies/{company}', [ConfigController::class, 'editCompany'])->name('companies.edit');
        Route::put('companies/{company}', [ConfigController::class, 'updateCompany'])->name('companies.update');
        Route::post('companies/{company}/module', [ConfigController::class, 'toggleModule'])->name('companies.module');
        Route::post('companies/{company}/competitors', [ConfigController::class, 'storeCompetitor'])->name('competitors.store');
        Route::delete('competitors/{competitor}', [ConfigController::class, 'destroyCompetitor'])->name('competitors.destroy');
    });

    // Radar của công ty đang chọn (admin luôn thấy; khách thấy khi được bật và đã mở cho khách)
    Route::middleware(['auth', 'company'])->prefix('radar')->name('radar.company.')->group(function () {
        Route::get('/', [CompanyRadarController::class, 'show'])->name('show');
        Route::get('trends', [CompanyRadarController::class, 'trends'])->name('trends');
        Route::get('ideas', [CompanyRadarController::class, 'ideas'])->name('ideas');
        Route::get('plans', [CompanyRadarController::class, 'plans'])->name('plans');
        Route::post('scores/{score}/feedback', [CompanyRadarController::class, 'feedback'])->name('feedback');
        Route::post('ideas/{idea}/status', [CompanyRadarController::class, 'ideaStatus'])->name('ideas.status');
        Route::post('ideas/{idea}/rewrite', [CompanyRadarController::class, 'rewrite'])->middleware('throttle:20,1')->name('ideas.rewrite');
    });
});
