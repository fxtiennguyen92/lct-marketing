@extends('layouts.app', ['title' => ($title ?? 'Radar').' · Radar'])
@section('content')
@php
    // Số bản ghi thô theo nguồn (cache 1 phút) để hiện cạnh mục menu
    $rawCounts = \Illuminate\Support\Facades\Cache::remember('radar:nav-counts', 60, fn () => \App\Modules\Radar\Models\RawItem::query()
        ->selectRaw('source, count(*) as total')->groupBy('source')->pluck('total', 'source')->all());
    $is = fn (string ...$routes) => request()->routeIs(...$routes);
    $currentSource = request()->route('source') ?? (isset($item) ? $item->source : null);

    // [route, tham số, icon, nhãn, đang xem?, số đếm, nhãn VN, tooltip]
    $sourceLinks = [];
    foreach (config('radar.sources') as $key => $s) {
        $sourceLinks[] = ['radar.admin.raw', $key, $s['icon'] ?? 'ti-database', trim(preg_replace('/\s*\(cần IP Việt Nam\)/u', '', $s['label'])),
            $is('radar.admin.raw*') && $currentSource === $key, $rawCounts[$key] ?? 0, str_contains($s['label'], 'IP Việt Nam'), $s['label']];
    }
    $link = fn ($route, $icon, $text, array $patterns) => [$route, null, $icon, $text, $is(...$patterns), 0, false, $text];
    $groups = [
        'sources' => ['Nguồn dữ liệu', $sourceLinks],
        'analysis' => ['Phân tích', [
            $link('radar.admin.trends', 'ti-trending-up', 'Trend', ['radar.admin.trends*']),
            $link('radar.admin.scores', 'ti-target-arrow', 'Chấm điểm', ['radar.admin.scores']),
            $link('radar.admin.ideas', 'ti-bulb', 'Ý tưởng', ['radar.admin.ideas']),
            $link('radar.admin.plans', 'ti-calendar', 'Kế hoạch', ['radar.admin.plans*']),
        ]],
        'ops' => ['Vận hành', [
            $link('radar.admin.runs', 'ti-history', 'Lần chạy', ['radar.admin.runs*']),
            $link('radar.admin.ai-calls', 'ti-sparkles', 'Nhật ký AI', ['radar.admin.ai-calls*']),
            $link('radar.admin.lab', 'ti-flask', 'Thử nghiệm', ['radar.admin.lab']),
            $link('radar.admin.config', 'ti-adjustments', 'Cấu hình', ['radar.admin.config', 'radar.admin.industries.*', 'radar.admin.companies.*']),
        ]],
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

{{--
    Menu trái (màn hình rộng):
    - nút thu gọn → chỉ còn cột icon (di chuột để xem tên)
    - bấm tên nhóm → thu gọn / mở nhóm; nhóm đang thu vẫn hiện mục đang xem
    Trạng thái được nhớ trong trình duyệt. Màn hình nhỏ: dải cuộn ngang như cũ.
--}}
<div x-data="radarNav" class="lg:grid lg:gap-6 items-start"
     :class="collapsed ? 'lg:grid-cols-[60px_minmax(0,1fr)]' : 'lg:grid-cols-[232px_minmax(0,1fr)]'">
    <aside class="lg:sticky lg:top-20 mb-4 lg:mb-0 min-w-0 lg:p-2 lg:rounded-lg lg:border lg:border-line lg:bg-[var(--lift-surface)] lg:shadow-[var(--lift-1)] lg:max-h-[calc(100vh-6rem)] lg:overflow-y-auto">
        <nav aria-label="Radar"
             class="flex lg:flex-col gap-1 overflow-x-auto lg:overflow-visible pb-2 lg:pb-0 border-b border-line lg:border-0 -mx-1 px-1">
            <div class="hidden lg:flex items-center mb-1" :class="collapsed ? 'justify-center' : 'justify-end'">
                <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="toggle()"
                        :title="collapsed ? 'Mở rộng menu' : 'Thu gọn menu'" :aria-label="collapsed ? 'Mở rộng menu' : 'Thu gọn menu'" :aria-expanded="(!collapsed).toString()">
                    <i class="ti" :class="collapsed ? 'ti-layout-sidebar-left-expand' : 'ti-layout-sidebar-left-collapse'"></i>
                </button>
            </div>

            <a href="{{ route('radar.admin.overview') }}" class="nav-link shrink-0 lg:w-full" :class="collapsed && 'lg:justify-center lg:px-0'" title="Tổng quan"
               @if($is('radar.admin.overview')) aria-current="page" @endif>
                <i class="ti ti-gauge"></i><span :class="collapsed && 'lg:hidden'">Tổng quan</span>
            </a>

            @foreach ($groups as $gKey => [$gLabel, $links])
                <span class="lg:hidden w-px bg-line mx-1 shrink-0"></span>
                {{-- Tiêu đề nhóm: bấm để thu gọn / mở --}}
                <button type="button" x-show="!collapsed" @click="toggleGroup('{{ $gKey }}')" :aria-expanded="isOpen('{{ $gKey }}').toString()"
                        class="hidden lg:flex w-full items-center gap-1 mt-3 mb-1 px-2.5 py-1 rounded-md text-[11px] font-semibold uppercase tracking-wider text-ink-3 hover:text-ink-2 hover:bg-surface-3 transition-colors">
                    <span>{{ $gLabel }}</span>
                    <i class="ti ti-chevron-down ml-auto transition-transform duration-150" :class="isOpen('{{ $gKey }}') ? '' : '-rotate-90'"></i>
                </button>
                <span x-show="collapsed" x-cloak class="hidden lg:block h-px bg-line my-2 mx-2"></span>

                @foreach ($links as [$route, $param, $icon, $text, $active, $count, $needsVn, $title])
                    <a href="{{ $param ? route($route, $param) : route($route) }}" title="{{ $title }}"
                       class="nav-link shrink-0 lg:w-full" :class="collapsed && 'lg:justify-center lg:px-0'"
                       @unless ($active) x-show="!desktop || collapsed || isOpen('{{ $gKey }}')" @endunless
                       @if ($active) aria-current="page" @endif>
                        <i class="ti {{ $icon }}"></i>
                        <span class="truncate" :class="collapsed && 'lg:hidden'">{{ $text }}</span>
                        @if ($needsVn)<span class="badge text-[10px] px-1 py-0 shrink-0" :class="collapsed && 'lg:hidden'" title="Cần IP Việt Nam">VN</span>@endif
                        @if ($count)
                            <span class="ml-auto pl-2 text-[11px] text-ink-3 num shrink-0" :class="collapsed && 'lg:hidden'">{{ number_format($count, 0, ',', '.') }}</span>
                        @endif
                    </a>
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
