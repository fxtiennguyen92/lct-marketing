<!DOCTYPE html>
<html lang="vi" data-palette="{{ auth()->user()?->paletteChoice() ?? \App\Models\User::DEFAULT_PALETTE }}"@if (auth()->user()?->isStaff()) data-palette-local @endif>
<head>@include('partials.head')</head>
<body class="min-h-screen">
@php($user = auth()->user())
<header class="sticky top-0 z-40 bg-bg/85 backdrop-blur-md border-b border-line no-print" x-data="{ nav: false, company: false, account: false }">
    <div class="max-w-[1480px] mx-auto px-4 lg:px-6 h-14 flex items-center gap-3">
        <a href="{{ route('dashboard') }}" class="shrink-0 flex items-center h-9" aria-label="Trang chủ"><x-logo compact /></a>

        @isset($currentCompany)
            <span class="hidden sm:block h-5 w-px bg-line"></span>
            <div class="relative min-w-0 shrink" @click.outside="company = false">
                <button type="button" @click="company = !company" class="btn btn-ghost max-w-full sm:max-w-[260px] text-ink" aria-haspopup="true" :aria-expanded="company">
                    <x-company-logo :company="$currentCompany" :size="20" />
                    <span class="truncate">{{ $currentCompany->name }}</span>
                    <i class="ti ti-selector text-ink-3"></i>
                </button>
                <div x-show="company" x-cloak x-transition.opacity.duration.150ms class="menu left-0 top-10 w-72 max-h-[60vh] overflow-auto">
                    <div class="px-2.5 pt-1.5 pb-1 text-[11px] text-ink-3">Chuyển công ty</div>
                    @foreach ($user->accessibleCompanies()->get(['id', 'name', 'logo_path']) as $c)
                        <form method="POST" action="{{ route('companies.switch', $c) }}">@csrf
                            <button class="menu-item">
                                <x-company-logo :company="$c" :size="20" />
                                <span class="truncate flex-1">{{ $c->name }}</span>
                                @if ($c->id === $currentCompany->id)<i class="ti ti-check text-accent"></i>@endif
                            </button>
                        </form>
                    @endforeach
                </div>
            </div>
        @endisset

        <nav class="hidden lg:flex items-center gap-1 ml-2" aria-label="Điều hướng chính">
            <a href="{{ route('dashboard') }}" class="nav-link" @if(request()->routeIs('dashboard', 'dashboard.channel', 'widgets.show', 'radar.company.*', 'progress.report', 'progress.tasks', 'mktplan.overview', 'mktplan.brief.*', 'mktplan.personas.*', 'mktplan.plans.*', 'mktplan.posts.*')) aria-current="page" @endif><i class="ti ti-layout-dashboard"></i>Dashboard</a>
            @if ($user->isStaff())
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" class="nav-link" @click="open = !open" :aria-expanded="open" aria-haspopup="true" @if(request()->routeIs('sources.*', 'progress.setup.*')) aria-current="page" @endif>
                        <i class="ti ti-plug"></i>Nguồn dữ liệu<i class="ti ti-chevron-down text-ink-3 -mr-1"></i>
                    </button>
                    <div x-show="open" x-cloak x-transition.opacity.duration.150ms class="menu left-0 top-10 w-72">
                        <a href="{{ route('sources.index') }}" class="menu-item"><i class="ti ti-chart-dots"></i><span>GA4, GSC, Ads, Meta<span class="block text-xs text-ink-3">Analytics, Search Console, Google Ads, Facebook/Instagram</span></span></a>
                        @if (isset($currentCompany) && \App\Support\Packages::enabled($currentCompany, \App\Support\Packages::PROGRESS))
                        <a href="{{ route('progress.setup.index') }}" class="menu-item"><i class="ti ti-table"></i><span>Google Sheet tiến độ<span class="block text-xs text-ink-3">Các sheet Timeline → Tiến độ thực hiện</span></span></a>
                        @endif
                    </div>
                </div>
                <a href="{{ route('admin.companies.index') }}" class="nav-link" @if(request()->routeIs('admin.companies.*')) aria-current="page" @endif><i class="ti ti-building"></i>Công ty</a>
                <a href="{{ route('admin.users.index') }}" class="nav-link" @if(request()->routeIs('admin.users.*')) aria-current="page" @endif><i class="ti ti-users"></i>Người dùng</a>
                @if (\Illuminate\Support\Facades\Route::has('seocheck.staff.index'))
                    <a href="{{ route('seocheck.staff.index') }}" class="nav-link" @if(request()->routeIs('seocheck.staff.*', 'seocheck.admin.*')) aria-current="page" @endif><i class="ti ti-radar-2"></i>Check SEO</a>
                @endif
                {{-- Cài đặt: kết nối chung (quản trị), hướng dẫn thiết lập, khu vực vận hành Radar (quản trị) --}}
                @php($radarOps = \App\Modules\Radar\Support\RadarAccess::canOperate($user))
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" class="nav-link" @click="open = !open" :aria-expanded="open" aria-haspopup="true" @if(request()->routeIs('admin.settings*', 'guide', 'radar.admin.*', 'mktplan.admin.*')) aria-current="page" @endif>
                        <i class="ti ti-settings"></i>Cài đặt<i class="ti ti-chevron-down text-ink-3 -mr-1"></i>
                    </button>
                    <div x-show="open" x-cloak x-transition.opacity.duration.150ms class="menu left-0 top-10 w-72">
                        @if ($user->isAdmin())
                            <a href="{{ route('admin.settings') }}" class="menu-item" @if(request()->routeIs('admin.settings*')) aria-current="page" @endif><i class="ti ti-key"></i><span>Kết nối GSA, Meta<span class="block text-xs text-ink-3">Google Service Account, Meta System User</span></span></a>
                        @endif
                        <a href="{{ route('guide') }}" class="menu-item" @if(request()->routeIs('guide')) aria-current="page" @endif><i class="ti ti-book"></i><span>Hướng dẫn<span class="block text-xs text-ink-3">Thiết lập khách hàng mới</span></span></a>
                        @if ($user->isAdmin())
                            <a href="{{ route('mktplan.admin.config') }}" class="menu-item" @if(request()->routeIs('mktplan.admin.*')) aria-current="page" @endif><i class="ti ti-calendar-stats"></i><span>Plan Marketing<span class="block text-xs text-ink-3">Model AI, đơn giá sản xuất, benchmark quảng cáo</span></span></a>
                        @endif
                        @if ($radarOps)
                            <a href="{{ route('radar.admin.overview') }}" class="menu-item" @if(request()->routeIs('radar.admin.*')) aria-current="page" @endif><i class="ti ti-radar"></i><span>Radar<span class="block text-xs text-ink-3">Vận hành: nguồn, trend, ngành, máy thu thập</span></span></a>
                        @endif
                    </div>
                </div>
            @endif
        </nav>

        <div class="ml-auto shrink-0 flex items-center gap-0.5 sm:gap-1">
            <x-palette-switcher />
            <x-theme-toggle />
            <div class="relative" @click.outside="account = false">
                <button type="button" @click="account = !account" class="btn btn-ghost btn-icon" aria-label="Tài khoản" :aria-expanded="account">
                    <i class="ti ti-user-circle"></i>
                </button>
                <div x-show="account" x-cloak x-transition.opacity.duration.150ms class="menu right-0 top-10 w-60">
                    <div class="px-2.5 py-2 border-b border-line mb-1">
                        <div class="text-[13px] font-medium truncate">{{ $user->name }}</div>
                        <div class="text-xs text-ink-3 truncate">{{ $user->email }} · {{ $user->role->label() }}</div>
                    </div>
                    <a href="{{ route('profile.edit') }}" class="menu-item"><i class="ti ti-key"></i>Đổi mật khẩu</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf
                        <button class="menu-item"><i class="ti ti-logout"></i>Đăng xuất</button>
                    </form>
                </div>
            </div>
            <button type="button" class="btn btn-ghost btn-icon lg:hidden" @click="nav = !nav" aria-label="Mở menu" :aria-expanded="nav">
                <i class="ti" :class="nav ? 'ti-x' : 'ti-menu-2'"></i>
            </button>
        </div>
    </div>
    <nav x-show="nav" x-cloak x-transition.opacity class="lg:hidden border-t border-line px-4 py-2 flex flex-col gap-1" aria-label="Điều hướng (mobile)">
        <a href="{{ route('dashboard') }}" class="nav-link"><i class="ti ti-layout-dashboard"></i>Dashboard</a>
        @if ($user->isStaff())
            <a href="{{ route('sources.index') }}" class="nav-link"><i class="ti ti-plug"></i>Nguồn: GA4, GSC, Ads, Meta</a>
            @if (isset($currentCompany) && \App\Support\Packages::enabled($currentCompany, \App\Support\Packages::PROGRESS))
                <a href="{{ route('progress.setup.index') }}" class="nav-link"><i class="ti ti-table"></i>Nguồn: Google Sheet tiến độ</a>
            @endif
            <a href="{{ route('admin.companies.index') }}" class="nav-link"><i class="ti ti-building"></i>Công ty</a>
            <a href="{{ route('admin.users.index') }}" class="nav-link"><i class="ti ti-users"></i>Người dùng</a>
            @if (\Illuminate\Support\Facades\Route::has('seocheck.staff.index'))
                <a href="{{ route('seocheck.staff.index') }}" class="nav-link"><i class="ti ti-radar-2"></i>Check SEO</a>
            @endif
            <p class="px-2 pt-2 text-[11px] text-ink-3">Cài đặt</p>
            @if ($user->isAdmin())
                <a href="{{ route('admin.settings') }}" class="nav-link"><i class="ti ti-key"></i>Kết nối GSA, Meta</a>
            @endif
            <a href="{{ route('guide') }}" class="nav-link"><i class="ti ti-book"></i>Hướng dẫn</a>
            @if ($user->isAdmin())
                <a href="{{ route('mktplan.admin.config') }}" class="nav-link"><i class="ti ti-calendar-stats"></i>Plan Marketing</a>
            @endif
            @if (\App\Modules\Radar\Support\RadarAccess::canOperate($user))
                <a href="{{ route('radar.admin.overview') }}" class="nav-link"><i class="ti ti-radar"></i>Radar</a>
            @endif
        @endif
    </nav>
</header>

<main class="max-w-[1480px] mx-auto px-4 lg:px-6 pt-5 lg:pt-6 pb-16 lg:pb-20">
    @yield('content')
</main>
<footer class="border-t border-line">
    <div class="max-w-[1480px] mx-auto px-4 lg:px-6 py-4 flex flex-wrap items-center gap-x-3 gap-y-1 text-[12px] text-ink-3">
        @isset($currentCompany)
            <span class="inline-flex items-center gap-2 text-ink-2 font-medium"><x-company-logo :company="$currentCompany" :size="16" />{{ $currentCompany->name }}</span>
            <span aria-hidden="true">·</span>
        @endisset
        <span>{{ \Illuminate\Support\Str::ucfirst(now()->locale('vi')->isoFormat('dddd, DD/MM/YYYY')) }}</span>
        <span class="ml-auto">{{ config('app.name') }}</span>
    </div>
</footer>
@include('partials.toasts')
</body>
</html>
