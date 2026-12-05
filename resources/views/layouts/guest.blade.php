<!DOCTYPE html>
<html lang="vi" data-palette="{{ auth()->user()?->paletteChoice() ?? \App\Models\User::DEFAULT_PALETTE }}"@if (auth()->user()?->isStaff()) data-palette-local @endif>
<head>@include('partials.head')</head>
<body class="min-h-screen">
    <div class="min-h-screen grid lg:grid-cols-[1fr_minmax(0,560px)]">
        <aside class="hidden lg:flex flex-col justify-between gap-8 p-10 border-r border-line bg-surface overflow-hidden">
            <x-logo />

            <div class="w-full max-w-[560px] self-center">
                <x-hero-art />
            </div>

            <div class="max-w-md">
                <p class="text-[26px] leading-[34px] font-semibold tracking-tight">Toàn bộ kết quả marketing, gói gọn trên một màn hình.</p>
                <p class="mt-3 text-ink-2">Website, tìm kiếm và mạng xã hội của từng khách hàng được tổng hợp mỗi ngày. So sánh từng kỳ và thấy ngay điều gì đang thay đổi.</p>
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
