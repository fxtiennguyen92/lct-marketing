<!DOCTYPE html>
<html lang="vi" data-theme="{{ $theme }}" data-palette="{{ auth()->user()?->paletteChoice() ?? 'c' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Báo cáo {{ $company->name }} · {{ $range->label() }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-surface">
<div class="max-w-[820px] mx-auto px-6 py-8" x-data="report(@js(['widgets' => $widgets, 'autoPrint' => $autoPrint]))">
    <div class="no-print flex items-center gap-2 mb-6 p-3 rounded-md bg-surface-3 text-[13px]">
        <i class="ti ti-printer"></i>
        <span>Chọn "Lưu thành PDF" trong hộp thoại in. Bật "Đồ hoạ nền" để giữ màu.</span>
        <button type="button" class="btn btn-sm btn-primary ml-auto" onclick="window.print()">In / Lưu PDF</button>
    </div>

    <header class="flex items-start justify-between gap-6 pb-5 mb-6 border-b border-line">
        <div>
            <p class="text-xs text-ink-3 mb-1">Báo cáo marketing</p>
            <h1 class="text-[26px] leading-8 font-semibold tracking-tight">{{ $company->name }}</h1>
            <p class="text-ink-2 mt-1 num">{{ $range->label() }}@if ($range->compare !== 'none') · so với {{ $range->compare === 'year' ? 'cùng kỳ năm trước' : 'kỳ trước' }}@endif</p>
        </div>
        <div class="text-right shrink-0">
            <x-logo />
            <p class="text-xs text-ink-3 mt-2">Xuất ngày {{ now()->format('d/m/Y H:i') }}</p>
        </div>
    </header>

    <div class="space-y-5">
        @foreach ($widgets as $w)
            <section class="print-block widget" style="height: {{ max(220, min(560, $w['h'] * 64)) }}px">
                <header class="widget-head">
                    <h2 class="widget-title">{{ $w['title'] }}</h2>
                    @if ($w['provider'])<span class="source-tag">{{ ['ga4' => 'GA4', 'gsc' => 'GSC', 'facebook' => 'FB', 'instagram' => 'IG'][$w['provider']] }}</span>@endif
                </header>
                <div class="widget-body" data-report-widget="{{ $w['id'] }}">
                    <div class="skeleton h-full"></div>
                </div>
            </section>
        @endforeach
    </div>

    <footer class="mt-8 pt-4 border-t border-line text-xs text-ink-3">
        Nguồn: Google Analytics 4, Google Search Console, Meta Graph API. Search Console có độ trễ khoảng 2–3 ngày.
    </footer>
</div>
</body>
</html>
