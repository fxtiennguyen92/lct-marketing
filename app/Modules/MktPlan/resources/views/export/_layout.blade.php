{{-- Khung trang in (PDF). Tham số: $company, $plan, $orientation ('portrait'|'landscape'), $slot nội dung --}}
<!DOCTYPE html>
<html lang="vi" data-palette="{{ \App\Models\User::DEFAULT_PALETTE }}" data-theme="light">
<head>
    @include('partials.head', ['title' => $plan->title])
    <meta name="robots" content="noindex, nofollow">
    <style>
        @page { size: A4 {{ $orientation }}; margin: {{ $orientation === 'landscape' ? '10mm 12mm' : '14mm 14mm' }}; }
        @media print {
            html, body { background: #fff !important; }
            .card { box-shadow: none !important; }
            .page-break { break-before: page; }
            a { color: inherit; text-decoration: none; }
        }
        .slide { min-height: {{ $orientation === 'landscape' ? '180mm' : 'auto' }}; }
    </style>
</head>
<body class="bg-bg">
<div class="no-print sticky top-0 z-10 bg-surface border-b border-line">
    <div class="max-w-5xl mx-auto px-4 h-12 flex items-center gap-3 text-[13px]">
        <a href="{{ route('mktplan.plans.show', $plan) }}" class="text-ink-2 hover:text-ink"><i class="ti ti-arrow-left"></i> Quay lại kế hoạch</a>
        <span class="text-ink-3">Bấm "In / Lưu PDF", chọn máy in "Lưu thành PDF" (Save as PDF), khổ A4 {{ $orientation === 'landscape' ? 'ngang' : 'dọc' }}.</span>
        <button type="button" class="btn btn-sm btn-primary ml-auto" onclick="window.print()"><i class="ti ti-printer"></i>In / Lưu PDF</button>
    </div>
</div>
<main class="max-w-5xl mx-auto px-4 py-6 print:p-0 print:max-w-none">
    {{ $slot }}
</main>
</body>
</html>
