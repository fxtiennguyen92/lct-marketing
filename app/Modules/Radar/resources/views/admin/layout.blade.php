@extends('layouts.app', ['title' => ($title ?? 'Radar').' · Radar'])
@section('content')
@php
    // Số bản ghi thô theo nguồn (cache 1 phút) để hiện cạnh mục menu
    $rawCounts = \Illuminate\Support\Facades\Cache::remember('radar:nav-counts', 60, fn () => \App\Modules\Radar\Models\RawItem::query()
        ->selectRaw('source, count(*) as total')->groupBy('source')->pluck('total', 'source')->all());
    $is = fn (string ...$routes) => request()->routeIs(...$routes);
    $currentSource = request()->route('source') ?? (isset($item) ? $item->source : null);

    $nav = fn ($href, $icon, $text, bool $active, array $extra = []) => ['href' => $href, 'icon' => $icon, 'text' => $text, 'active' => $active] + $extra;
    $sourceItems = [];
    foreach (config('radar.sources') as $key => $s) {
        $needsVn = str_contains($s['label'], 'IP Việt Nam');
        $sourceItems[] = $nav(route('radar.admin.raw', $key), $s['icon'] ?? 'ti-database', trim(preg_replace('/\s*\(cần IP Việt Nam\)/u', '', $s['label'])),
            $is('radar.admin.raw*') && $currentSource === $key,
            ['count' => $rawCounts[$key] ?? 0, 'title' => $s['label']] + ($needsVn ? ['badge' => 'VN', 'badge_title' => 'Cần IP Việt Nam'] : []));
    }
    $groups = [
        ['key' => 'sources', 'label' => 'Nguồn dữ liệu', 'items' => $sourceItems],
        ['key' => 'analysis', 'label' => 'Phân tích', 'items' => [
            $nav(route('radar.admin.trends'), 'ti-trending-up', 'Trend', $is('radar.admin.trends*')),
            $nav(route('radar.admin.scores'), 'ti-target-arrow', 'Chấm điểm', $is('radar.admin.scores')),
            $nav(route('radar.admin.ideas'), 'ti-bulb', 'Ý tưởng', $is('radar.admin.ideas')),
            $nav(route('radar.admin.plans'), 'ti-calendar', 'Kế hoạch', $is('radar.admin.plans*')),
        ]],
        ['key' => 'ops', 'label' => 'Vận hành', 'items' => [
            $nav(route('radar.admin.runs'), 'ti-history', 'Lần chạy', $is('radar.admin.runs*')),
            $nav(route('radar.admin.ai-calls'), 'ti-sparkles', 'Nhật ký AI', $is('radar.admin.ai-calls*')),
            $nav(route('radar.admin.lab'), 'ti-flask', 'Thử nghiệm', $is('radar.admin.lab')),
            $nav(route('radar.admin.config'), 'ti-adjustments', 'Cấu hình', $is('radar.admin.config', 'radar.admin.industries.*', 'radar.admin.companies.*')),
        ]],
    ];
    $top = [$nav(route('radar.admin.overview'), 'ti-gauge', 'Tổng quan', $is('radar.admin.overview'))];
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

<div x-data="sideNav('radar')" :class="gridClass" class="lg:grid lg:gap-6 items-start">
    <x-side-nav :top="$top" :groups="$groups" aria-label="Radar" />

    <div class="min-w-0">
        @include('partials.flash')
        @yield('radar')
    </div>
</div>
@endsection
