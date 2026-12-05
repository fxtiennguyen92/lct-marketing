@extends('layouts.company', ['title' => 'Chi tiết tiến độ'])
@section('page')
@php($statusOptions = \App\Modules\Progress\Models\ProgressTask::STATUSES + \App\Modules\Progress\Models\ProgressTask::LATE)
@include('progress::report.header', ['heading' => 'Chi tiết tiến độ',
    'slot' => new \Illuminate\Support\HtmlString(
        view('progress::report.select', ['field' => 'work_group', 'label' => 'Nhóm việc', 'all' => 'Tất cả nhóm việc', 'options' => $options, 'filters' => $filters])->render()
        .'<div><label class="label" for="status">Trạng thái</label><select class="select w-auto" id="status" name="status"><option value="">Mọi trạng thái</option>'
        .collect($statusOptions)->map(fn ($l, $k) => '<option value="'.e($k).'"'.(($filters['status'] ?? '') === $k ? ' selected' : '').'>'.e($l).'</option>')->implode('')
        .'</select></div><div><label class="label" for="q">Tìm</label><input class="input w-52" id="q" name="q" value="'.e($filters['q'] ?? '').'" placeholder="Công việc, mục…"></div>'
    )])
@php($fmt = fn ($d) => $d?->format('d/m/Y') ?? '')
@php($num = fn ($n) => $n === null ? null : rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ','))
{{--
    Viền dọc chỉ ở: sau cột Công việc, đầu nhóm Dự kiến, đầu nhóm Thực tế, hai bên cột % HT.
    Bảng dùng border-separate (không gộp viền) để viền của cột cố định Công việc đi theo cột khi cuộn ngang.
    Nhóm Thực tế: ô dữ liệu nền đậm, tiêu đề nền nhạt hơn.
--}}
@php($actual = 'bg-surface-3')
@php($actualHead = 'bg-surface-2 text-ink')
@php($line = 'border-line')

<section class="card">
    <header class="px-4 py-3 border-b border-line"><h2 class="font-semibold text-[14px]">{{ number_format($list->total(), 0, ',', '.') }} task <span class="font-normal text-ink-3 text-xs">· mới nhất trước</span></h2></header>
    <div class="overflow-x-auto">
    <table class="table text-[13px] border-separate border-spacing-0">
        <thead>
            <tr>
                <th rowspan="2" class="align-middle border-r {{ $line }}">Công việc</th>
                <th rowspan="2" class="align-middle">Kênh</th>
                <th rowspan="2" class="align-middle">Nhóm việc</th>
                <th rowspan="2" class="align-middle">Nghiệp vụ</th>
                <th rowspan="2" class="align-middle">Ưu tiên</th>
                <th colspan="3" class="text-center border-l {{ $line }}">Dự kiến</th>
                <th colspan="3" class="text-center border-l {{ $line }} {{ $actualHead }}">Thực tế</th>
                <th rowspan="2" class="align-middle text-right border-l border-r {{ $line }}" title="Hoàn thành KPIs ÷ KPIs dự kiến">% HT</th>
                <th rowspan="2" class="align-middle">Trạng thái</th>
            </tr>
            <tr>
                {{-- left-auto: ô đầu của dòng tiêu đề thứ 2 không phải cột Công việc nên không ghim khi cuộn ngang --}}
                <th class="left-auto shadow-none border-l {{ $line }}">Ngày bắt đầu</th><th>Ngày hoàn thành</th><th class="text-right">KPIs</th>
                <th class="border-l {{ $line }} {{ $actualHead }}">Ngày bắt đầu</th><th class="{{ $actualHead }}">Ngày hoàn thành</th><th class="text-right {{ $actualHead }}">Hoàn thành KPIs</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($list as $t)
            <tr>
                <td class="min-w-[220px] max-w-[320px] border-r {{ $line }}"><div class="font-medium">{{ \Illuminate\Support\Str::limit($t->task, 120) ?: '(không tên)' }}</div>
                    <div class="text-xs text-ink-3">{{ $files->count() > 1 ? $t->source?->title.' · ' : '' }}{{ $t->sheet_title }} · dòng {{ $t->row_number }}{{ $t->group_name ? ' · '.$t->group_name : '' }}</div>
                    @if ($t->warnings)<div class="text-xs text-warning" title="{{ implode(' · ', $t->warnings) }}"><i class="ti ti-alert-triangle"></i> {{ count($t->warnings) }} ô trong file cần xem lại</div>@endif</td>
                <td class="whitespace-nowrap">{{ $t->channel }}</td>
                <td class="whitespace-nowrap">{{ $t->work_group }}</td>
                <td class="whitespace-nowrap">{{ $t->business }}</td>
                <td class="whitespace-nowrap">{{ $t->priority }}</td>
                <td class="whitespace-nowrap border-l {{ $line }}">{{ $fmt($t->plan_start) }}</td><td class="whitespace-nowrap">{{ $fmt($t->plan_end) }}</td>
                <td class="text-right num">{{ $num($t->plan_kpi) ?? $t->plan_kpi_text }}</td>
                <td class="whitespace-nowrap border-l {{ $line }} {{ $actual }}">{{ $fmt($t->actual_start) }}</td><td class="whitespace-nowrap {{ $actual }}">{{ $fmt($t->actual_end) }}</td>
                <td class="text-right num {{ $actual }}">{{ $num($t->actual_kpi) ?? $t->actual_kpi_text }}</td>
                <td class="text-right num border-l border-r {{ $line }}">{{ $t->completion_percent !== null ? round($t->completion_percent).'%' : '' }}</td>
                <td>
                    <div class="flex flex-wrap gap-1">
                        <span class="badge {{ ['done' => 'badge-success', 'in_progress' => 'badge-accent'][$t->status] ?? '' }}">{{ \App\Modules\Progress\Models\ProgressTask::STATUSES[$t->status] }}</span>
                        @foreach ($t->lateBadges($today) as [$text, $tone])<span class="badge badge-{{ $tone }} whitespace-nowrap">{{ $text }}</span>@endforeach
                    </div>
                </td>
            </tr>
        @empty
            <tr><td colspan="13" class="text-center text-ink-2 py-8">Không có task khớp bộ lọc.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</section>
<div class="mt-4">{{ $list->links() }}</div>
@endsection
