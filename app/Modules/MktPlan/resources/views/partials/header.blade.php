{{--
    Tiêu đề chung của các trang Plan Marketing + thanh các bước:
    Brief & persona → Kế hoạch → Chiến dịch → Lịch nội dung → Ngân sách → Duyệt & góp ý.
    Các bước sau Brief mở kế hoạch đang xem ($plan), không có thì kế hoạch mới nhất.
    Tham số: $company, $heading, $sub (tuỳ chọn), $plan (tuỳ chọn), $actions (HTML, tuỳ chọn)
--}}
@php($staff = auth()->user()->isStaff())
@php($current = $plan ?? \App\Modules\MktPlan\Models\Plan::where('company_id', $company->id)->when(! $staff, fn ($q) => $q->where('status', '!=', 'draft'))->latest()->first())
@php($steps = array_values(array_filter([
    $staff ? ['icon' => 'ti-id-badge-2', 'label' => 'Brief & persona', 'href' => route('mktplan.brief.edit'), 'active' => ['mktplan.brief.*', 'mktplan.personas.*']] : null,
    ['icon' => 'ti-target-arrow', 'label' => 'Kế hoạch', 'href' => $current ? route('mktplan.plans.show', $current) : route('mktplan.plans.index'), 'active' => ['mktplan.plans.index', 'mktplan.plans.create', 'mktplan.plans.show']],
    ['icon' => 'ti-speakerphone', 'label' => 'Chiến dịch', 'href' => $current ? route('mktplan.plans.campaigns', $current) : null, 'active' => ['mktplan.plans.campaigns']],
    ['icon' => 'ti-calendar-event', 'label' => 'Lịch nội dung', 'href' => $current ? route('mktplan.plans.calendar', $current) : null, 'active' => ['mktplan.plans.calendar']],
    ['icon' => 'ti-currency-dong', 'label' => 'Ngân sách', 'href' => $current ? route('mktplan.plans.budget', $current) : null, 'active' => ['mktplan.plans.budget']],
    ['icon' => 'ti-message-check', 'label' => 'Duyệt & góp ý', 'href' => $current ? route('mktplan.plans.review', $current) : null, 'active' => ['mktplan.plans.review']],
])))
<div class="flex flex-wrap items-center gap-3 mb-4">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2.5 min-w-0">
            <x-company-logo :company="$company" :size="30" /><span class="truncate">{{ $heading }}</span>
        </h1>
        @isset($sub)<p class="text-[13px] text-ink-2 mt-0.5">{{ $sub }}</p>@endisset
    </div>
    @isset($actions)<div class="ml-auto flex flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
</div>

<nav class="card p-1.5 mb-5 flex gap-1 overflow-x-auto no-print" aria-label="Các bước lập kế hoạch">
    @foreach ($steps as $i => $s)
        @php($isCurrent = request()->routeIs(...$s['active']))
        @if ($s['href'])
            <a href="{{ $s['href'] }}" @if ($isCurrent) aria-current="step" @endif
               class="flex items-center gap-2 shrink-0 rounded-md px-3 py-2 text-[13px] {{ $isCurrent ? 'bg-accent-soft text-accent font-medium' : 'text-ink-2 hover:bg-surface-2 hover:text-ink' }}">
                <span class="w-5 h-5 rounded-full text-[11px] flex items-center justify-center {{ $isCurrent ? 'bg-accent text-on-accent' : 'bg-surface-3' }}">{{ $i + 1 }}</span>
                <i class="ti {{ $s['icon'] }}"></i>{{ $s['label'] }}
            </a>
        @else
            <span class="flex items-center gap-2 shrink-0 rounded-md px-3 py-2 text-[13px] text-ink-3" title="Tạo kế hoạch trước">
                <span class="w-5 h-5 rounded-full text-[11px] flex items-center justify-center bg-surface-3">{{ $i + 1 }}</span>
                <i class="ti {{ $s['icon'] }}"></i>{{ $s['label'] }}
            </span>
        @endif
        @if (! $loop->last)<i class="ti ti-chevron-right self-center text-ink-3 shrink-0"></i>@endif
    @endforeach
</nav>

@isset($plan)
    @include('mktplan::plans._bar', ['plan' => $plan])
@endisset

@include('partials.flash')
