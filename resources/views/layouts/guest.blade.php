<!DOCTYPE html>
<html lang="vi" data-palette="{{ auth()->user()?->paletteChoice() ?? 'c' }}">
<head>@include('partials.head')</head>
<body class="min-h-screen">
    <div class="min-h-screen grid lg:grid-cols-[1fr_minmax(0,560px)]">
        <aside class="hidden lg:flex flex-col justify-between gap-10 p-10 border-r border-line bg-surface overflow-hidden">
            <x-logo />

            {{-- Khối màu trang trí: màu lấy từ bảng màu hiện tại nên đổi theo sáng/tối và A/B/C --}}
            <div class="mosaic w-full max-w-[440px]" aria-hidden="true">
                <div class="tile tile-a">
                    <div class="flex items-center gap-1.5 text-xs opacity-80"><i class="ti ti-chart-line"></i>Phiên truy cập · 30 ngày</div>
                    <div class="mt-auto">
                        <div class="text-[34px] leading-none font-semibold num tracking-tight">48.210</div>
                        <div class="text-[13px] mt-1.5 opacity-90"><i class="ti ti-arrow-up-right"></i> 12,4% so với kỳ trước</div>
                    </div>
                    <div class="tile-bars">
                        @foreach ([38, 52, 45, 61, 57, 72, 66, 84, 78, 100] as $i => $h)
                            <span style="height: {{ $h }}%; animation-delay: {{ 300 + $i * 40 }}ms"></span>
                        @endforeach
                    </div>
                </div>
                <div class="tile tile-b"><i class="ti ti-search"></i><span>SEO</span></div>
                <div class="tile tile-c"><i class="ti ti-brand-facebook"></i></div>
                <div class="tile tile-d">
                    <svg viewBox="0 0 120 60" preserveAspectRatio="none" class="w-full h-full">
                        <polyline points="0,48 15,42 30,45 45,30 60,34 75,20 90,24 105,10 120,14" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
                    </svg>
                </div>
                <div class="tile tile-e">
                    <div class="text-xs text-ink-2">Tỷ lệ chuyển đổi</div>
                    <div class="text-[22px] font-semibold num mt-1">3,1%</div>
                    <div class="flex gap-1 mt-auto">
                        @foreach (['--series-1', '--series-3', '--series-4', '--series-6'] as $c)
                            <span class="h-1.5 flex-1 rounded-full" style="background: var({{ $c }})"></span>
                        @endforeach
                    </div>
                </div>
                <div class="tile tile-f"><i class="ti ti-brand-instagram"></i></div>
            </div>

            <div class="max-w-md">
                <p class="text-[26px] leading-[34px] font-semibold tracking-tight">GA4, Search Console, Facebook và Instagram trên cùng một màn hình.</p>
                <p class="mt-3 text-ink-2">Dữ liệu được lưu lại mỗi ngày nên luôn xem lại được quá khứ, kể cả khi API thay đổi.</p>
            </div>
            <p class="text-xs text-ink-3">© {{ date('Y') }} LicorMarketing · LiMar</p>
        </aside>
        <main class="flex flex-col">
            <div class="flex items-center justify-between p-4 lg:justify-end">
                <span class="lg:hidden"><x-logo /></span>
                <x-theme-toggle />
            </div>
            <div class="flex-1 flex items-center justify-center px-5 pb-16">
                <div class="w-full max-w-[360px] reveal">
                    @yield('content')
                </div>
            </div>
        </main>
    </div>
@include('partials.toasts')
</body>
</html>
