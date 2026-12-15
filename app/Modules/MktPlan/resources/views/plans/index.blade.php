@extends('layouts.company', ['title' => 'Kế hoạch · Plan Marketing'])
@section('page')
@php($staff = auth()->user()->isStaff())
@include('mktplan::partials.header', ['heading' => 'Kế hoạch marketing', 'sub' => $staff ? 'Mỗi kế hoạch có độ dài, tháng bắt đầu, loại mục tiêu và ngân sách riêng.' : 'Các kế hoạch gửi bạn xem và duyệt.'])

@if ($staff)
    <div class="flex flex-wrap items-center gap-3 mb-4">
        @unless ($completeness['ready'])
            <p class="text-[13px] text-warning flex items-center gap-1.5"><i class="ti ti-alert-triangle"></i>Brief mới đủ {{ $completeness['percent'] }}%. Kế hoạch càng sát khi brief càng đủ.</p>
        @endunless
        <a href="{{ route('mktplan.plans.create') }}" class="btn btn-primary ml-auto"><i class="ti ti-plus"></i>Tạo kế hoạch</a>
    </div>
@endif

@if ($plans->isEmpty())
    <div class="card p-10 text-center text-ink-2">
        <i class="ti ti-target-arrow text-3xl text-ink-3"></i>
        <p class="mt-2">{{ $staff ? 'Chưa có kế hoạch nào. Hoàn thiện brief rồi bấm "Tạo kế hoạch".' : 'Chưa có kế hoạch nào được gửi.' }}</p>
    </div>
@else
    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($plans as $p)
            @php($st = \App\Modules\MktPlan\Models\Plan::STATUSES[$p->status])
            <a href="{{ route('mktplan.plans.show', $p) }}" class="card p-4 hover:bg-surface-2 block">
                <div class="flex items-start gap-2">
                    <span class="font-semibold leading-snug">{{ $p->title }}</span>
                    <span class="badge {{ $st['badge'] }} ml-auto shrink-0">{{ $st['label'] }}</span>
                </div>
                <p class="mt-1 text-xs text-ink-3">{{ $p->periodLabel() }} · {{ \App\Modules\MktPlan\Models\Plan::MODES[$p->mode] }}</p>
                <div class="mt-3 flex gap-4 text-[13px] text-ink-2">
                    <span><i class="ti ti-speakerphone text-ink-3"></i> {{ $p->campaigns_count }} chiến dịch</span>
                    <span><i class="ti ti-calendar-event text-ink-3"></i> {{ $p->posts_count }} bài</span>
                    @if ($p->version > 1)<span>Bản {{ $p->version }}</span>@endif
                </div>
            </a>
        @endforeach
    </div>
@endif
@endsection
