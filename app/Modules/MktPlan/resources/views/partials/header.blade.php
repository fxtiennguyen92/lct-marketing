{{--
    Tiêu đề chung của các trang Plan Marketing + thanh các bước của quy trình
    (Brief → Kế hoạch 6 tháng → Chiến dịch → Lịch nội dung → Khách duyệt).
    Tham số: $heading, $sub (tuỳ chọn), $actions (slot HTML, tuỳ chọn)
--}}
@php($steps = [
    ['key' => 'brief', 'icon' => 'ti-id-badge-2', 'label' => 'Brief & persona', 'route' => 'mktplan.brief.edit', 'active' => ['mktplan.brief.*', 'mktplan.personas.*']],
    ['key' => 'plan', 'icon' => 'ti-target-arrow', 'label' => 'Kế hoạch 6 tháng', 'route' => null],
    ['key' => 'campaigns', 'icon' => 'ti-speakerphone', 'label' => 'Chiến dịch', 'route' => null],
    ['key' => 'calendar', 'icon' => 'ti-calendar-event', 'label' => 'Lịch nội dung', 'route' => null],
    ['key' => 'review', 'icon' => 'ti-message-check', 'label' => 'Khách duyệt', 'route' => null],
])
<div class="flex flex-wrap items-center gap-3 mb-4">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2.5 min-w-0">
            <x-company-logo :company="$company" :size="30" /><span class="truncate">{{ $heading }}</span>
        </h1>
        @isset($sub)<p class="text-[13px] text-ink-2 mt-0.5">{{ $sub }}</p>@endisset
    </div>
    @isset($actions)<div class="ml-auto flex flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
</div>

<nav class="card p-1.5 mb-5 flex gap-1 overflow-x-auto" aria-label="Các bước lập kế hoạch">
    @foreach ($steps as $i => $s)
        @php($current = isset($s['active']) && request()->routeIs(...$s['active']))
        @if ($s['route'])
            <a href="{{ route($s['route']) }}" @if ($current) aria-current="step" @endif
               class="flex items-center gap-2 shrink-0 rounded-md px-3 py-2 text-[13px] {{ $current ? 'bg-accent-soft text-accent font-medium' : 'text-ink-2 hover:bg-surface-2 hover:text-ink' }}">
                <span class="w-5 h-5 rounded-full text-[11px] flex items-center justify-center {{ $current ? 'bg-accent text-on-accent' : 'bg-surface-3' }}">{{ $i + 1 }}</span>
                <i class="ti {{ $s['icon'] }}"></i>{{ $s['label'] }}
            </a>
        @else
            <span class="flex items-center gap-2 shrink-0 rounded-md px-3 py-2 text-[13px] text-ink-3" title="Đang làm, có ở giai đoạn sau">
                <span class="w-5 h-5 rounded-full text-[11px] flex items-center justify-center bg-surface-3">{{ $i + 1 }}</span>
                <i class="ti {{ $s['icon'] }}"></i>{{ $s['label'] }}<span class="badge text-[10px] px-1 py-0">Sắp có</span>
            </span>
        @endif
        @if (! $loop->last)<i class="ti ti-chevron-right self-center text-ink-3 shrink-0"></i>@endif
    @endforeach
</nav>

@include('partials.flash')
