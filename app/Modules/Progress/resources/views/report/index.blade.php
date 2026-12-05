@extends('layouts.company', ['title' => 'Tiến độ thực hiện'])
@section('page')
@include('progress::report.header', ['heading' => 'Tiến độ thực hiện'])
@php($detail = fn (array $add) => route('progress.tasks', array_merge($filters, $add)))

@if ($summary['total'] === 0)
    <div class="card p-10 text-center text-ink-2">Không có task nào trong khoảng thời gian này.
        @if ($files->isEmpty() || ! $files->contains(fn ($f) => $f->last_imported_at))Chưa nhập dữ liệu từ Google Sheet.@else Thử chọn khoảng thời gian dài hơn.@endif
    </div>
@else
<div class="grid grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6 gap-3 mb-5">
    <a href="{{ $detail([]) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Tổng task</div><div class="text-2xl font-semibold num mt-1">{{ number_format($summary['total'], 0, ',', '.') }}</div>
        <div class="mt-2">@include('progress::report.bar', ['s' => $summary])</div></a>
    <a href="{{ $detail(['status' => 'in_progress']) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Đang thực hiện</div><div class="text-2xl font-semibold num mt-1 text-accent">{{ $summary['in_progress_pct'] }}%</div><div class="text-xs text-ink-3">{{ $summary['in_progress'] }} task</div></a>
    <a href="{{ $detail(['status' => 'done']) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Hoàn thành</div><div class="text-2xl font-semibold num mt-1 text-success">{{ $summary['done_pct'] }}%</div><div class="text-xs text-ink-3">{{ $summary['done'] }} task · chưa bắt đầu {{ $summary['not_started'] }}</div></a>
    <a href="{{ $detail(['status' => 'start_late']) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Bắt đầu chậm</div><div class="text-2xl font-semibold num mt-1 {{ $summary['start_late'] ? 'text-warning' : '' }}">{{ $summary['start_late'] }}</div><div class="text-xs text-ink-3">{{ $summary['start_late_pct'] }}%{{ $summary['avg_start_delay'] ? ' · TB trễ '.$summary['avg_start_delay'].' ngày' : '' }}</div></a>
    <a href="{{ $detail(['status' => 'end_late']) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Hoàn thành chậm</div><div class="text-2xl font-semibold num mt-1 {{ $summary['end_late'] ? 'text-danger' : '' }}">{{ $summary['end_late'] }}</div><div class="text-xs text-ink-3">{{ $summary['end_late_pct'] }}%{{ $summary['avg_end_delay'] ? ' · TB trễ '.$summary['avg_end_delay'].' ngày' : '' }}</div></a>
    <div class="card p-4"><div class="text-xs text-ink-2">% hoàn thành KPI trung bình</div><div class="text-2xl font-semibold num mt-1">{{ $summary['avg_completion'] !== null ? $summary['avg_completion'].'%' : '—' }}</div><div class="text-xs text-ink-3">KPI thực tế ÷ KPI dự kiến</div></div>
</div>

<section class="card overflow-x-auto">
    <header class="px-4 py-3 border-b border-line flex items-center gap-3">
        <h2 class="font-semibold text-[14px]">Theo kênh</h2>
        <span class="text-xs text-ink-3 ml-auto flex items-center gap-3"><span class="inline-flex items-center gap-1"><i class="inline-block w-2 h-2 rounded-full bg-success"></i>Hoàn thành</span><span class="inline-flex items-center gap-1"><i class="inline-block w-2 h-2 rounded-full bg-accent"></i>Đang làm</span><span class="inline-flex items-center gap-1"><i class="inline-block w-2 h-2 rounded-full bg-surface-3"></i>Chưa bắt đầu</span></span>
    </header>
    <table class="table">
        <thead><tr><th>Kênh</th><th class="text-right">Task</th><th class="w-48">Trạng thái</th><th class="text-right">Đang làm</th><th class="text-right">Hoàn thành</th><th class="text-right">Bắt đầu chậm</th><th class="text-right">Hoàn thành chậm</th><th class="text-right">TB trễ HT</th><th class="text-right">% KPI TB</th></tr></thead>
        <tbody>
        @foreach ($channels as $name => $s)
            @php($ch = $name === '(Chưa ghi kênh)' ? '__none__' : $name)
            <tr>
                <td class="font-medium"><a class="hover:underline" href="{{ $detail(['channel' => $ch]) }}">{{ $name }}</a></td>
                <td class="text-right num">{{ $s['total'] }}</td>
                <td>@include('progress::report.bar', ['s' => $s])</td>
                <td class="text-right num">{{ $s['in_progress_pct'] }}%</td>
                <td class="text-right num">{{ $s['done_pct'] }}%</td>
                <td class="text-right num"><a class="hover:underline {{ $s['start_late'] ? 'text-warning' : '' }}" href="{{ $detail(['channel' => $ch, 'status' => 'start_late']) }}">{{ $s['start_late'] }}</a> <span class="text-ink-3 text-xs">({{ $s['start_late_pct'] }}%)</span></td>
                <td class="text-right num"><a class="hover:underline {{ $s['end_late'] ? 'text-danger' : '' }}" href="{{ $detail(['channel' => $ch, 'status' => 'end_late']) }}">{{ $s['end_late'] }}</a> <span class="text-ink-3 text-xs">({{ $s['end_late_pct'] }}%)</span></td>
                <td class="text-right num">{{ $s['avg_end_delay'] !== null ? $s['avg_end_delay'].' ngày' : '—' }}</td>
                <td class="text-right num">{{ $s['avg_completion'] !== null ? $s['avg_completion'].'%' : '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>
@endif
@endsection
