{{-- Thanh thông tin kế hoạch đang xem: trạng thái, thời gian, nút gửi/duyệt, xuất file. Tham số: $plan --}}
@php($staff = auth()->user()->isStaff())
@php($st = \App\Modules\MktPlan\Models\Plan::STATUSES[$plan->status])
<div class="card px-4 py-3 mb-5 flex flex-wrap items-center gap-x-4 gap-y-2 no-print">
    <div class="min-w-0">
        <div class="flex items-center gap-2">
            <span class="font-semibold truncate">{{ $plan->title }}</span>
            <span class="badge {{ $st['badge'] }}">{{ $st['label'] }}</span>
            @if ($plan->version > 1)<span class="badge">Bản {{ $plan->version }}</span>@endif
        </div>
        <p class="text-xs text-ink-3 mt-0.5">{{ $plan->periodLabel() }} · {{ \App\Modules\MktPlan\Models\Plan::MODES[$plan->mode] }} · Ngân sách {{ mb_strtolower(\App\Modules\MktPlan\Models\Plan::BUDGET_MODES[$plan->budget_mode]) }}
            @if ($plan->sent_at) · gửi khách {{ $plan->sent_at->format('d/m/Y') }}@endif
            @if ($plan->approved_at) · duyệt {{ $plan->approved_at->format('d/m/Y') }}@endif
        </p>
    </div>
    <div class="ml-auto flex flex-wrap items-center gap-2">
        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
            <button type="button" class="btn btn-sm" @click="open = !open" :aria-expanded="open"><i class="ti ti-download"></i>Xuất<i class="ti ti-chevron-down text-ink-3"></i></button>
            <div x-show="open" x-cloak x-transition.opacity.duration.150ms class="menu right-0 top-10 w-64">
                <a class="menu-item" target="_blank" href="{{ route('mktplan.plans.export', [$plan, 'document']) }}"><i class="ti ti-file-type-pdf"></i><span>PDF tài liệu<span class="block text-xs text-ink-3">A4 dọc, đủ các phần</span></span></a>
                <a class="menu-item" target="_blank" href="{{ route('mktplan.plans.export', [$plan, 'slides']) }}"><i class="ti ti-presentation"></i><span>PDF trình bày<span class="block text-xs text-ink-3">A4 ngang, mỗi trang một ý</span></span></a>
                <a class="menu-item" href="{{ route('mktplan.plans.calendar.csv', $plan) }}"><i class="ti ti-file-spreadsheet"></i><span>Lịch nội dung (CSV)<span class="block text-xs text-ink-3">Mở bằng Excel, Google Sheets</span></span></a>
            </div>
        </div>
        @if ($staff)
            @if ($plan->status === 'approved')
                <form method="POST" action="{{ route('mktplan.plans.reopen', $plan) }}" onsubmit="return confirm('Mở lại kế hoạch đã duyệt để sửa? Sửa xong cần gửi lại cho khách.')">@csrf
                    <button class="btn btn-sm"><i class="ti ti-lock-open"></i>Mở lại để sửa</button>
                </form>
            @else
                <form method="POST" action="{{ route('mktplan.plans.send', $plan) }}" onsubmit="return confirm('{{ $plan->sent_at ? 'Gửi lại kế hoạch cho khách (bản '.($plan->version + 1).')?' : 'Gửi kế hoạch cho khách duyệt? Khách sẽ thấy kế hoạch trên dashboard.' }}')">@csrf
                    <button class="btn btn-sm btn-primary"><i class="ti ti-send"></i>{{ $plan->sent_at ? 'Gửi lại khách' : 'Gửi khách duyệt' }}</button>
                </form>
            @endif
        @elseif (in_array($plan->status, ['sent', 'changes'], true))
            <form method="POST" action="{{ route('mktplan.plans.approve', $plan) }}" onsubmit="return confirm('Duyệt toàn bộ kế hoạch? Các chiến dịch và bài chưa có ý kiến sẽ được tính là đã duyệt.')">@csrf
                <button class="btn btn-sm btn-primary"><i class="ti ti-circle-check"></i>Duyệt kế hoạch</button>
            </form>
        @endif
    </div>
</div>
