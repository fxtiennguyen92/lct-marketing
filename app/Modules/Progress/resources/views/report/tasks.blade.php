@extends('layouts.company', ['title' => 'Chi tiết tiến độ'])
@section('page')
@php($statusOptions = \App\Modules\Progress\Models\ProgressTask::STATUSES + ['start_late' => 'Bắt đầu chậm', 'end_late' => 'Hoàn thành chậm'])
@include('progress::report.header', ['heading' => 'Chi tiết tiến độ', 'extra' => array_filter(['status' => $filters['status'] ?? null, 'q' => $filters['q'] ?? null]),
    'slot' => new \Illuminate\Support\HtmlString(
        '<div><label class="label" for="status">Trạng thái</label><select class="select w-auto" id="status" name="status"><option value="">Mọi trạng thái</option>'
        .collect($statusOptions)->map(fn ($l, $k) => '<option value="'.e($k).'"'.(($filters['status'] ?? '') === $k ? ' selected' : '').'>'.e($l).'</option>')->implode('')
        .'</select></div><div><label class="label" for="q">Tìm</label><input class="input w-52" id="q" name="q" value="'.e($filters['q'] ?? '').'" placeholder="Công việc, nhóm…"></div>'
    )])
@php($fmt = fn ($d) => $d?->format('d/m/Y') ?? '')
@php($num = fn ($n) => $n === null ? null : rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ','))

<section class="card overflow-x-auto">
    <header class="px-4 py-3 border-b border-line"><h2 class="font-semibold text-[14px]">{{ number_format($list->total(), 0, ',', '.') }} task <span class="font-normal text-ink-3 text-xs">· mới nhất trước</span></h2></header>
    <table class="table text-[13px]">
        <thead>
            <tr><th rowspan="2">Công việc</th><th rowspan="2">Kênh</th><th colspan="3" class="text-center">Dự kiến</th><th colspan="3" class="text-center">Thực tế</th><th rowspan="2" class="text-right">% HT</th><th rowspan="2">Trạng thái</th></tr>
            <tr><th>Start</th><th>Deadline</th><th class="text-right">KPIs</th><th>Start</th><th>Deadline</th><th class="text-right">KPIs</th></tr>
        </thead>
        <tbody>
        @forelse ($list as $t)
            <tr>
                <td class="max-w-[340px]"><div class="font-medium">{{ \Illuminate\Support\Str::limit($t->task, 120) ?: '(không tên)' }}</div>
                    <div class="text-xs text-ink-3">{{ $files->count() > 1 ? $t->source?->title.' · ' : '' }}{{ $t->sheet_title }} · dòng {{ $t->row_number }}{{ $t->group_name ? ' · '.$t->group_name : '' }}{{ $t->priority ? ' · ưu tiên '.$t->priority : '' }}</div>
                    @if ($t->warnings)<div class="text-xs text-warning" title="{{ implode(' · ', $t->warnings) }}"><i class="ti ti-alert-triangle"></i> {{ count($t->warnings) }} ô trong file cần xem lại</div>@endif</td>
                <td>{{ $t->channel }}</td>
                <td class="whitespace-nowrap">{{ $fmt($t->plan_start) }}</td><td class="whitespace-nowrap">{{ $fmt($t->plan_end) }}</td>
                <td class="text-right num">{{ $num($t->plan_kpi) ?? $t->plan_kpi_text }}</td>
                <td class="whitespace-nowrap">{{ $fmt($t->actual_start) }}</td><td class="whitespace-nowrap">{{ $fmt($t->actual_end) }}</td>
                <td class="text-right num">{{ $num($t->actual_kpi) ?? $t->actual_kpi_text }}</td>
                <td class="text-right num">{{ $t->completion_percent !== null ? round($t->completion_percent).'%' : '' }}</td>
                <td>
                    <div class="flex flex-wrap gap-1">
                        <span class="badge {{ ['done' => 'badge-success', 'in_progress' => 'badge-accent'][$t->status] ?? '' }}">{{ \App\Modules\Progress\Models\ProgressTask::STATUSES[$t->status] }}</span>
                        @foreach ($t->lateBadges($today) as [$text, $tone])<span class="badge badge-{{ $tone }} whitespace-nowrap">{{ $text }}</span>@endforeach
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="10" class="text-center text-ink-2 py-8">Không có task khớp bộ lọc.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
<div class="mt-4">{{ $list->links() }}</div>
@endsection
