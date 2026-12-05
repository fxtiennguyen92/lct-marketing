@extends('layouts.company', ['title' => 'Tiến độ thực hiện'])
@section('page')
@include('progress::report.header', ['heading' => 'Tiến độ thực hiện'])
@php($detail = fn (array $add) => route('progress.tasks', array_merge($filters, $add)))

@if ($summary['total'] === 0)
    <div class="card p-10 text-center text-ink-2">Không có task nào khớp bộ lọc.
        @if (! $files->contains(fn ($f) => $f->last_imported_at))Chưa nhập dữ liệu từ Google Sheet.@else Thử chọn khoảng thời gian dài hơn hoặc bỏ bớt bộ lọc.@endif
    </div>
@else
@php($card = fn (string $label, $value, string $sub, ?array $link = null, string $tone = '') => compact('label', 'value', 'sub', 'link', 'tone'))
@php($cards = [
    $card('Chưa thực hiện', $summary['not_started_pct'].'%', $summary['not_started'].' task', ['status' => 'not_started']),
    $card('Đang thực hiện', $summary['in_progress_pct'].'%', $summary['in_progress'].' task', ['status' => 'in_progress'], 'text-accent'),
    $card('Hoàn tất', $summary['done_pct'].'%', $summary['done'].' task', ['status' => 'done'], 'text-success'),
    $card('Bắt đầu chậm', $summary['start_late'], $summary['start_late_pct'].'%'.($summary['avg_start_delay'] ? ' · TB trễ '.$summary['avg_start_delay'].' ngày' : ''), ['status' => 'start_late'], $summary['start_late'] ? 'text-warning' : ''),
    $card('Hoàn thành chậm', $summary['end_late'], $summary['end_late_pct'].'%'.($summary['avg_end_delay'] ? ' · TB trễ '.$summary['avg_end_delay'].' ngày' : ''), ['status' => 'end_late'], $summary['end_late'] ? 'text-danger' : ''),
    $card('% hoàn thành KPI TB', $summary['avg_completion'] !== null ? $summary['avg_completion'].'%' : '—', 'Hoàn thành KPIs ÷ KPIs dự kiến'),
])
<div class="grid grid-cols-2 md:grid-cols-4 2xl:grid-cols-7 gap-3 mb-5">
    <a href="{{ $detail([]) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Tổng task</div><div class="text-2xl font-semibold num mt-1">{{ number_format($summary['total'], 0, ',', '.') }}</div>
        <div class="mt-2">@include('progress::report.bar', ['s' => $summary])</div></a>
    @foreach ($cards as $c)
        <{{ $c['link'] ? 'a' : 'div' }} @if ($c['link']) href="{{ $detail($c['link']) }}" @endif class="card p-4 {{ $c['link'] ? 'hover:bg-surface-2' : '' }}">
            <div class="text-xs text-ink-2">{{ $c['label'] }}</div>
            <div class="text-2xl font-semibold num mt-1 {{ $c['tone'] }}">{{ $c['value'] }}</div>
            <div class="text-xs text-ink-3">{{ $c['sub'] }}</div>
        </{{ $c['link'] ? 'a' : 'div' }}>
    @endforeach
</div>

{{-- Tỉ lệ nhóm việc --}}
<section class="card mb-5">
    <header class="px-4 py-3 border-b border-line flex items-center gap-3">
        <h2 class="font-semibold text-[14px]">Tỉ lệ nhóm việc</h2>
        <span class="text-xs text-ink-3">% số task của từng nhóm việc · bấm để xem chi tiết</span>
    </header>
    @if (count($workGroups) === 1 && $workGroups[0]['value'] === '')
        <p class="px-4 py-4 text-[13px] text-ink-2">File chưa có cột Nhóm việc{{ auth()->user()->isStaff() ? ', hoặc chưa chọn cột này ở Cấu hình nguồn' : '' }}.</p>
    @else
        <div class="p-4 grid gap-x-6 gap-y-4 sm:grid-cols-2 xl:grid-cols-4">
            @foreach ($workGroups as $g)
                <a href="{{ $detail(['work_group' => $g['value'] === '' ? '__none__' : $g['value']]) }}" class="group block rounded-md -m-2 p-2 hover:bg-surface-2">
                    <div class="flex items-baseline gap-2">
                        <span class="text-[13px] font-medium truncate {{ $g['value'] === '' ? 'text-ink-3' : '' }}">{{ $g['value'] === '' ? \App\Modules\Progress\Support\Report::EMPTY['work_group'] : $g['value'] }}</span>
                        <span class="ml-auto text-lg font-semibold num">{{ $g['pct'] }}%</span>
                    </div>
                    <div class="mt-1.5 h-1.5 rounded-full bg-surface-3 overflow-hidden"><div class="h-full rounded-full bg-accent" style="width: {{ $g['pct'] }}%"></div></div>
                    <div class="mt-1 text-xs text-ink-3">{{ $g['count'] }} task · hoàn tất {{ $g['done_pct'] }}%</div>
                </a>
            @endforeach
        </div>
    @endif
</section>

<div class="space-y-5">
    @include('progress::report.breakdown', ['title' => 'Theo kênh', 'label' => 'Kênh', 'field' => 'channel', 'rows' => $channels])
    @if (count($businesses) === 1 && array_key_first($businesses) === '')
        <section class="card px-4 py-4 text-[13px] text-ink-2"><b class="text-ink font-medium">Theo nghiệp vụ:</b> file chưa có cột Nghiệp vụ{{ auth()->user()->isStaff() ? ', hoặc chưa chọn cột này ở Cấu hình nguồn' : '' }}.</section>
    @else
        @include('progress::report.breakdown', ['title' => 'Theo nghiệp vụ', 'label' => 'Nghiệp vụ', 'field' => 'business', 'rows' => $businesses])
    @endif
</div>
@endif
@endsection
