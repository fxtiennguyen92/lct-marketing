<?php

use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AnnotationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\CompanyLogoController;
use App\Http\Controllers\CompanySwitchController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataSourceController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\PasswordChangeController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\WidgetController;
use Illuminate\Support\Facades\Route;

// Cron qua web cho hosting chỉ có cron dạng HTTP (xem CronController)
Route::get('cron/{token}', CronController::class)->middleware('throttle:30,1')->name('cron');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:10,1');
    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    // Đặt mật khẩu mới bắt buộc (tài khoản do quản trị viên tạo / gửi lại thông tin)
    Route::get('password/change', [PasswordChangeController::class, 'edit'])->name('password.change');
    Route::put('password/change', [PasswordChangeController::class, 'update'])->name('password.change.update');

    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile/password', [ProfileController::class, 'password'])->name('profile.password');
    Route::post('preferences/palette', [PreferenceController::class, 'palette'])->name('preferences.palette');

    Route::get('companies/select', [CompanySwitchController::class, 'index'])->name('companies.select');
    Route::post('companies/{company}/switch', [CompanySwitchController::class, 'switch'])->name('companies.switch');
    Route::get('companies/{company}/logo', CompanyLogoController::class)->name('companies.logo');

    // Mọi thứ bên dưới gắn với công ty đang chọn
    Route::middleware('company')->group(function () {
        Route::get('/', [DashboardController::class, 'show'])->name('dashboard');
        // Dashboard riêng của từng kênh (Google Web, Google Ads, Facebook, Instagram)
        Route::get('channels/{channel}', [DashboardController::class, 'channel'])->name('dashboard.channel');

        Route::post('widgets', [WidgetController::class, 'store'])->name('widgets.store');
        Route::put('widgets/layout', [WidgetController::class, 'layout'])->name('widgets.layout');
        Route::get('widgets/{widget}/data', [WidgetController::class, 'data'])->name('widgets.data');
        Route::get('widgets/{widget}', [WidgetController::class, 'show'])->whereNumber('widget')->name('widgets.show');
        Route::get('widgets/{widget}/detail', [WidgetController::class, 'detail'])->name('widgets.detail');
        Route::get('widgets/{widget}/export', [WidgetController::class, 'export'])->name('widgets.export');
        Route::delete('widgets/{widget}', [WidgetController::class, 'destroy'])->name('widgets.destroy');
        Route::post('widgets/reset', [WidgetController::class, 'reset'])->name('widgets.reset');

        Route::get('annotations', [AnnotationController::class, 'index'])->name('annotations.index');
        Route::post('annotations', [AnnotationController::class, 'store'])->name('annotations.store');
        Route::delete('annotations/{annotation}', [AnnotationController::class, 'destroy'])->name('annotations.destroy');

        // Kết nối dữ liệu: chỉ admin/manager
        Route::middleware('staff')->group(function () {
            Route::get('sources', [DataSourceController::class, 'index'])->name('sources.index');
            Route::put('sources/{provider}', [DataSourceController::class, 'update'])->name('sources.update');
            Route::post('sources/{provider}/test', [DataSourceController::class, 'test'])->name('sources.test');
            Route::post('sources/{provider}/sync', [DataSourceController::class, 'sync'])->name('sources.sync');
            Route::delete('sources/{provider}', [DataSourceController::class, 'destroy'])->name('sources.destroy');

            Route::post('connections/facebook/token', [ConnectionController::class, 'storeToken'])->name('connections.token');
            Route::delete('connections/facebook', [ConnectionController::class, 'destroy'])->name('connections.destroy');
        });
    });

    Route::get('guide', GuideController::class)->middleware('staff')->name('guide');

    Route::prefix('admin')->name('admin.')->middleware('staff')->group(function () {
        Route::resource('companies', CompanyController::class)->except('show');
        Route::post('companies/{company}/packages/{package}', [CompanyController::class, 'package'])->name('companies.package');
        Route::resource('users', UserController::class)->except('show');
        Route::post('users/{user}/credentials', [UserController::class, 'resendCredentials'])->middleware('throttle:10,1')->name('users.credentials');

        // Kết nối dùng chung cho mọi khách hàng: chỉ quản trị viên
        Route::middleware('staff:admin')->group(function () {
            Route::get('settings', [SettingsController::class, 'edit'])->name('settings');
            Route::post('settings/google', [SettingsController::class, 'updateGoogle'])->name('settings.google');
            Route::post('settings/meta', [SettingsController::class, 'updateMeta'])->name('settings.meta');
            Route::post('settings/meta-app', [SettingsController::class, 'updateMetaApp'])->name('settings.meta-app');
            Route::post('settings/{key}/test', [SettingsController::class, 'test'])->name('settings.test');
            Route::delete('settings/{key}', [SettingsController::class, 'destroy'])->name('settings.destroy');
        });
    });
});
