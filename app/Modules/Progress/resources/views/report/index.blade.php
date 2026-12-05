@extends('layouts.company', ['title' => 'Tiến độ thực hiện'])
@section('page')
@php
    $fmt = fn ($d) => $d?->format('d/m/Y') ?? '';
    $q = fn (array $add) => route('progress.report', array_filter(array_merge($filters, $add), fn ($v) => $v !== null && $v !== ''));
@endphp
<div class="flex flex-wrap items-center gap-3 mb-4">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2.5 min-w-0">
            <x-company-logo :company="$company" :size="30" /><span class="truncate">Tiến độ thực hiện</span>
        </h1>
        <p class="text-[13px] text-ink-2 mt-0.5">{{ $files->count() }} file Google Sheet · cập nhật gần nhất {{ $files->max('last_imported_at')?->format('d/m/Y H:i') ?? 'chưa nhập' }} · trễ tính đến hôm nay {{ now()->format('d/m/Y') }}</p>
    </div>
    @if (auth()->user()->isStaff())
        <a href="{{ route('progress.setup.index') }}" class="btn btn-ghost btn-sm ml-auto"><i class="ti ti-adjustments"></i>Cấu hình nguồn</a>
    @endif
</div>
@include('partials.flash')

<form method="GET" class="flex flex-wrap items-end gap-2 mb-4">
    @if ($files->count() > 1)
        <div><label class="label">File</label><select class="select w-auto" name="file" onchange="this.form.sheet.value=''; this.form.submit()"><option value="">Tất cả file</option>@foreach ($files as $f)<option value="{{ $f->id }}" @selected(($filters['file'] ?? '') == $f->id)>{{ $f->title }}</option>@endforeach</select></div>
    @endif
    <div><label class="label">Sheet</label><select class="select w-auto" name="sheet" onchange="this.form.submit()"><option value="">Tất cả sheet</option>@foreach ($sheetOptions as $o)<option @selected(($filters['sheet'] ?? '') === $o)>{{ $o }}</option>@endforeach</select></div>
    <div><label class="label">Kênh</label><select class="select w-auto" name="channel" onchange="this.form.submit()"><option value="">Tất cả kênh</option>@foreach ($channelOptions as $o)<option @selected(($filters['channel'] ?? '') === $o)>{{ $o }}</option>@endforeach<option value="__none__" @selected(($filters['channel'] ?? '') === '__none__')>(Chưa ghi kênh)</option></select></div>
    @if (array_filter($filters))<a href="{{ route('progress.report') }}" class="btn btn-ghost">Bỏ lọc</a>@endif
</form>

@if ($summary['total'] === 0)
    <div class="card p-10 text-center text-ink-2">Chưa có task nào{{ array_filter($filters) ? ' khớp bộ lọc' : '' }}.@if (! $files->contains(fn ($f) => $f->last_imported_at) && auth()->user()->isStaff()) <a href="{{ route('progress.setup.index') }}" class="text-accent hover:underline">Nhập dữ liệu</a>@endif</div>
@else
{{-- Chỉ số tổng --}}
<div class="grid grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6 gap-3 mb-5">
    <div class="card p-4"><div class="text-xs text-ink-2">Tổng task</div><div class="text-2xl font-semibold num mt-1">{{ number_format($summary['total'], 0, ',', '.') }}</div>
        <div class="mt-2">@include('progress::report.bar', ['s' => $summary])</div></div>
    <a href="{{ $q(['status' => 'in_progress', 'late' => null]) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Đang thực hiện</div><div class="text-2xl font-semibold num mt-1 text-accent">{{ $summary['in_progress_pct'] }}%</div><div class="text-xs text-ink-3">{{ $summary['in_progress'] }} task</div></a>
    <a href="{{ $q(['status' => 'done', 'late' => null]) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Hoàn thành</div><div class="text-2xl font-semibold num mt-1 text-success">{{ $summary['done_pct'] }}%</div><div class="text-xs text-ink-3">{{ $summary['done'] }} task · chưa bắt đầu {{ $summary['not_started'] }}</div></a>
    <a href="{{ $q(['late' => 'start', 'status' => null]) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Bắt đầu chậm</div><div class="text-2xl font-semibold num mt-1 {{ $summary['start_late'] ? 'text-warning' : '' }}">{{ $summary['start_late'] }}</div><div class="text-xs text-ink-3">{{ $summary['start_late_pct'] }}%{{ $summary['avg_start_delay'] ? ' · TB trễ '.$summary['avg_start_delay'].' ngày' : '' }}</div></a>
    <a href="{{ $q(['late' => 'end', 'status' => null]) }}" class="card p-4 hover:bg-surface-2"><div class="text-xs text-ink-2">Hoàn thành chậm</div><div class="text-2xl font-semibold num mt-1 {{ $summary['end_late'] ? 'text-danger' : '' }}">{{ $summary['end_late'] }}</div><div class="text-xs text-ink-3">{{ $summary['end_late_pct'] }}%{{ $summary['avg_end_delay'] ? ' · TB trễ '.$summary['avg_end_delay'].' ngày' : '' }}</div></a>
    <div class="card p-4"><div class="text-xs text-ink-2">% hoàn thành KPI trung bình</div><div class="text-2xl font-semibold num mt-1">{{ $summary['avg_completion'] !== null ? $summary['avg_completion'].'%' : '—' }}</div><div class="text-xs text-ink-3">KPI thực tế ÷ KPI dự kiến</div></div>
</div>

{{-- Theo kênh --}}
<section class="card overflow-x-auto mb-5">
    <header class="px-4 py-3 border-b border-line flex items-center gap-3">
        <h2 class="font-semibold text-[14px]">Theo kênh</h2>
        <span class="text-xs text-ink-3 ml-auto flex items-center gap-3"><span class="inline-flex items-center gap-1"><i class="inline-block w-2 h-2 rounded-full bg-success"></i>Hoàn thành</span><span class="inline-flex items-center gap-1"><i class="inline-block w-2 h-2 rounded-full bg-accent"></i>Đang làm</span><span class="inline-flex items-center gap-1"><i class="inline-block w-2 h-2 rounded-full bg-surface-3"></i>Chưa bắt đầu</span></span>
    </header>
    <table class="table">
        <thead><tr><th>Kênh</th><th class="text-right">Task</th><th class="w-48">Trạng thái</th><th class="text-right">Đang làm</th><th class="text-right">Hoàn thành</th><th class="text-right">Bắt đầu chậm</th><th class="text-right">Hoàn thành chậm</th><th class="text-right">TB trễ HT</th><th class="text-right">% KPI TB</th></tr></thead>
        <tbody>
        @foreach ($channels as $name => $s)
            <tr>
                <td class="font-medium"><a class="hover:underline" href="{{ $q(['channel' => $name === '(Chưa ghi kênh)' ? '__none__' : $name]) }}">{{ $name }}</a></td>
                <td class="text-right num">{{ $s['total'] }}</td>
                <td>@include('progress::report.bar', ['s' => $s])</td>
                <td class="text-right num">{{ $s['in_progress_pct'] }}%</td>
                <td class="text-right num">{{ $s['done_pct'] }}%</td>
                <td class="text-right num {{ $s['start_late'] ? 'text-warning' : '' }}">{{ $s['start_late'] }} <span class="text-ink-3 text-xs">({{ $s['start_late_pct'] }}%)</span></td>
                <td class="text-right num {{ $s['end_late'] ? 'text-danger' : '' }}">{{ $s['end_late'] }} <span class="text-ink-3 text-xs">({{ $s['end_late_pct'] }}%)</span></td>
                <td class="text-right num">{{ $s['avg_end_delay'] !== null ? $s['avg_end_delay'].' ngày' : '—' }}</td>
                <td class="text-right num">{{ $s['avg_completion'] !== null ? $s['avg_completion'].'%' : '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>

@if (count($sheets) > 1)
<details class="card mb-5">
    <summary class="px-4 py-3 cursor-pointer font-semibold text-[14px]">Theo sheet ({{ count($sheets) }})</summary>
    <div class="overflow-x-auto border-t border-line">
        <table class="table">
            <thead><tr><th>Sheet</th><th class="text-right">Task</th><th class="w-48">Trạng thái</th><th class="text-right">Hoàn thành</th><th class="text-right">Bắt đầu chậm</th><th class="text-right">Hoàn thành chậm</th></tr></thead>
            <tbody>
            @foreach ($sheets as $name => $s)
                <tr><td class="font-medium"><a class="hover:underline" href="{{ $q(['sheet' => $name]) }}">{{ $name }}</a></td><td class="text-right num">{{ $s['total'] }}</td>
                    <td>@include('progress::report.bar', ['s' => $s])</td><td class="text-right num">{{ $s['done_pct'] }}%</td>
                    <td class="text-right num">{{ $s['start_late'] }}</td><td class="text-right num">{{ $s['end_late'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
</details>
@endif

{{-- Danh sách task --}}
<section class="card overflow-x-auto">
    <header class="px-4 py-3 border-b border-line">
        <form method="GET" class="flex flex-wrap items-end gap-2">
            @foreach (['file', 'sheet', 'channel'] as $keep)@if (! empty($filters[$keep]))<input type="hidden" name="{{ $keep }}" value="{{ $filters[$keep] }}">@endif @endforeach
            <h2 class="font-semibold text-[14px] mr-auto self-center">Task ({{ $list->total() }})</h2>
            <input class="input w-56 max-w-full" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Tìm công việc, nhóm…">
            <select class="select w-auto" name="status"><option value="">Mọi trạng thái</option>@foreach (\App\Modules\Progress\Models\ProgressTask::STATUSES as $k => $v)<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
            <select class="select w-auto" name="late"><option value="">Mọi task</option><option value="start" @selected(($filters['late'] ?? '') === 'start')>Bắt đầu chậm</option><option value="end" @selected(($filters['late'] ?? '') === 'end')>Hoàn thành chậm</option></select>
            <button class="btn">Lọc</button>
        </form>
    </header>
    <table class="table text-[13px]">
        <thead>
            <tr><th rowspan="2">Công việc</th><th rowspan="2">Kênh</th><th colspan="3" class="text-center">Dự kiến</th><th colspan="3" class="text-center">Thực tế</th><th rowspan="2" class="text-right">% HT</th><th rowspan="2" class="text-right">Trễ BĐ</th><th rowspan="2" class="text-right">Trễ HT</th><th rowspan="2">Trạng thái</th></tr>
            <tr><th>Start</th><th>Deadline</th><th class="text-right">KPIs</th><th>Start</th><th>Deadline</th><th class="text-right">KPIs</th></tr>
        </thead>
        <tbody>
        @forelse ($list as $t)
            <tr>
                <td class="max-w-[320px]"><div class="font-medium">{{ \Illuminate\Support\Str::limit($t->task, 110) ?: '(không tên)' }}</div>
                    <div class="text-xs text-ink-3">{{ $files->count() > 1 ? $t->source?->title.' · ' : '' }}{{ $t->sheet_title }} · dòng {{ $t->row_number }}{{ $t->group_name ? ' · '.$t->group_name : '' }}{{ $t->priority ? ' · ưu tiên '.$t->priority : '' }}</div>
                    @if ($t->warnings)<div class="text-xs text-warning" title="{{ implode(' · ', $t->warnings) }}"><i class="ti ti-alert-triangle"></i> {{ count($t->warnings) }} ô cần xem lại</div>@endif</td>
                <td>{{ $t->channel }}</td>
                <td class="whitespace-nowrap">{{ $fmt($t->plan_start) }}</td><td class="whitespace-nowrap">{{ $fmt($t->plan_end) }}</td>
                <td class="text-right num">{{ $t->plan_kpi !== null ? rtrim(rtrim(number_format($t->plan_kpi, 2, ',', '.'), '0'), ',') : $t->plan_kpi_text }}</td>
                <td class="whitespace-nowrap">{{ $fmt($t->actual_start) }}</td><td class="whitespace-nowrap">{{ $fmt($t->actual_end) }}</td>
                <td class="text-right num">{{ $t->actual_kpi !== null ? rtrim(rtrim(number_format($t->actual_kpi, 2, ',', '.'), '0'), ',') : $t->actual_kpi_text }}</td>
                <td class="text-right num">{{ $t->completion_percent !== null ? round($t->completion_percent).'%' : '' }}</td>
                <td class="text-right num">@if ($t->isStartLate($today))<span class="text-warning">{{ $t->start_delay_days ?? 'chưa BĐ' }}</span>@else{{ $t->start_delay_days }}@endif</td>
                <td class="text-right num">@if ($t->isEndLate($today))<span class="text-danger">{{ $t->end_delay_days ?? 'quá hạn' }}</span>@else{{ $t->end_delay_days }}@endif</td>
                <td class="whitespace-nowrap"><span class="badge {{ ['done' => 'badge-success', 'in_progress' => 'badge-accent'][$t->status] ?? '' }}">{{ \App\Modules\Progress\Models\ProgressTask::STATUSES[$t->status] }}</span></td>
            </tr>
        @empty
            <tr><td colspan="12" class="text-center text-ink-2 py-8">Không có task khớp bộ lọc.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
<div class="mt-4">{{ $list->links() }}</div>
@endif
@endsection
