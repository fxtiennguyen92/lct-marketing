@extends('layouts.app', ['title' => ($title ?? 'Radar').' · Radar'])
@section('content')
@php
    $sources = config('radar.sources');
    // Số bản ghi thô theo nguồn (cache 1 phút) để hiện cạnh mục menu
    $rawCounts = \Illuminate\Support\Facades\Cache::remember('radar:nav-counts', 60, fn () => \App\Modules\Radar\Models\RawItem::query()
        ->selectRaw('source, count(*) as total')->groupBy('source')->pluck('total', 'source')->all());
    $is = fn (string ...$routes) => request()->routeIs(...$routes);
    $currentSource = request()->route('source') ?? (isset($item) ? $item->source : null);
    $groups = [
        'Phân tích' => [
            ['radar.admin.trends', 'ti-trending-up', 'Trend', ['radar.admin.trends*']],
            ['radar.admin.scores', 'ti-target-arrow', 'Chấm điểm', ['radar.admin.scores']],
            ['radar.admin.ideas', 'ti-bulb', 'Ý tưởng', ['radar.admin.ideas']],
            ['radar.admin.plans', 'ti-calendar', 'Kế hoạch', ['radar.admin.plans*']],
        ],
        'Vận hành' => [
            ['radar.admin.runs', 'ti-history', 'Lần chạy', ['radar.admin.runs*']],
            ['radar.admin.ai-calls', 'ti-sparkles', 'Nhật ký AI', ['radar.admin.ai-calls*']],
            ['radar.admin.lab', 'ti-flask', 'Thử nghiệm', ['radar.admin.lab']],
            ['radar.admin.config', 'ti-adjustments', 'Cấu hình', ['radar.admin.config', 'radar.admin.industries.*', 'radar.admin.companies.*']],
        ],
    ];
@endphp

<div class="flex flex-wrap items-center gap-3 mb-5">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2"><i class="ti ti-radar text-accent"></i>Radar</h1>
        <p class="text-[13px] text-ink-2 mt-0.5">Khu vực vận hành: mọi dữ liệu radar thu về, của mọi ngành. Chỉ quản trị viên thấy.</p>
    </div>
    @unless (config('radar.customer_access'))
        <span class="badge badge-warning ml-auto" title="RADAR_CUSTOMER_ACCESS=false">Khách hàng chưa thấy Radar</span>
    @endunless
</div>

<div class="lg:grid lg:grid-cols-[232px_minmax(0,1fr)] lg:gap-6 items-start">
    {{-- Menu trái (màn hình nhỏ: thành dải cuộn ngang phía trên) --}}
    <aside class="lg:sticky lg:top-20 mb-4 lg:mb-0">
        <nav aria-label="Radar" x-data x-init="if (window.innerWidth < 1024) $el.querySelector('[aria-current]')?.scrollIntoView({ inline: 'center', block: 'nearest' })" class="flex lg:flex-col gap-1 overflow-x-auto lg:overflow-visible pb-2 lg:pb-0 border-b border-line lg:border-0 -mx-1 px-1">
            <a href="{{ route('radar.admin.overview') }}" class="nav-link shrink-0 lg:w-full" @if($is('radar.admin.overview')) aria-current="page" @endif>
                <i class="ti ti-gauge"></i>Tổng quan
            </a>

            <div class="hidden lg:block mt-4 mb-1 px-2.5 text-[11px] font-semibold uppercase tracking-wider text-ink-3">Nguồn dữ liệu</div>
            @foreach ($sources as $key => $s)
                @php($needsVn = str_contains($s['label'], 'IP Việt Nam'))
                <a href="{{ route('radar.admin.raw', $key) }}" class="nav-link shrink-0 lg:w-full" title="{{ $s['label'] }}"
                   @if($is('radar.admin.raw*') && $currentSource === $key) aria-current="page" @endif>
                    <i class="ti {{ $s['icon'] ?? 'ti-database' }}"></i>
                    <span class="truncate">{{ trim(preg_replace('/\s*\(cần IP Việt Nam\)/u', '', $s['label'])) }}</span>
                    @if ($needsVn)<span class="badge text-[10px] px-1 py-0 shrink-0" title="Cần IP Việt Nam">VN</span>@endif
                    @if ($rawCounts[$key] ?? 0)
                        <span class="ml-auto pl-2 text-[11px] text-ink-3 num shrink-0">{{ number_format($rawCounts[$key], 0, ',', '.') }}</span>
                    @endif
                </a>
            @endforeach

            @foreach ($groups as $label => $links)
                <span class="lg:hidden w-px bg-line mx-1 shrink-0"></span>
                <div class="hidden lg:block mt-4 mb-1 px-2.5 text-[11px] font-semibold uppercase tracking-wider text-ink-3">{{ $label }}</div>
                @foreach ($links as [$route, $icon, $text, $patterns])
                    <a href="{{ route($route) }}" class="nav-link shrink-0 lg:w-full" @if($is(...$patterns)) aria-current="page" @endif><i class="ti {{ $icon }}"></i>{{ $text }}</a>
                @endforeach
            @endforeach
        </nav>
    </aside>

    <div class="min-w-0">
        @include('partials.flash')
        @yield('radar')
    </div>
</div>
@endsection
