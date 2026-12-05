@extends('layouts.app', ['title' => 'Xem trước '.$sheet->title])
@section('content')
<a href="{{ route('progress.setup.index', ['file' => $source->id]) }}" class="text-[13px] text-ink-2 hover:underline"><i class="ti ti-arrow-left"></i> {{ $source->title }}</a>
<div class="flex flex-wrap items-center gap-2 mt-2 mb-1">
    <h1 class="text-lg font-semibold">Xem trước: {{ $sheet->title }}</h1>
    @if ($mapping && ! $mapping->confirmed)<span class="badge badge-warning">Mẫu cột chưa lưu</span>@endif
</div>
<p class="text-[13px] text-ink-2 mb-3">
    Tiêu đề ở ô <code>{{ $sheet->headerCell() }}</code>, dữ liệu từ dòng {{ $sheet->data_start_row }}.
    {{ $counts['data'] ?? 0 }} dòng dữ liệu · {{ $counts['group'] ?? 0 }} dòng nhóm · {{ $counts['header'] ?? 0 }} dòng tiêu đề lặp lại
    @if ($warnings) · <span class="text-warning">{{ $warnings }} ô cần xem lại</span>@endif
</p>
@include('partials.flash')
@if ($mapping)
    <p class="text-xs text-ink-3 mb-3">Cột đang dùng:
        @foreach (\App\Modules\Progress\Support\Fields::ALL as $f => $def)
            <span class="whitespace-nowrap">{{ $def['label'] }} = <b>{{ $letter($mapping->mapping[$f] ?? null) ?? '—' }}</b></span>@if (! $loop->last) · @endif
        @endforeach
    </p>
@endif

<div class="card overflow-x-auto">
    <table class="table text-[13px]">
        <thead>
            <tr><th rowspan="2">Dòng</th><th rowspan="2">Loại</th><th rowspan="2">STT</th><th rowspan="2">Kênh</th><th rowspan="2">Nhóm việc</th><th rowspan="2">Nghiệp vụ</th><th rowspan="2">Công việc</th><th rowspan="2">Ưu tiên</th>
                <th colspan="3" class="text-center">Dự kiến</th><th colspan="3" class="text-center">Thực tế</th>
                <th colspan="4" class="text-center bg-accent-soft">Tính toán</th></tr>
            <tr><th>Ngày bắt đầu</th><th>Ngày hoàn thành</th><th class="text-right">KPIs</th><th>Ngày bắt đầu</th><th>Ngày hoàn thành</th><th class="text-right">Hoàn thành KPIs</th>
                <th class="text-right bg-accent-soft">Trễ BĐ</th><th class="text-right bg-accent-soft">Trễ HT</th><th class="text-right bg-accent-soft" title="KPI thực tế ÷ KPI dự kiến">% HT</th><th class="bg-accent-soft">Trạng thái</th></tr>
        </thead>
        <tbody>
        @php($fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '')
        @forelse ($entries as $e)
            @if ($e['type'] === 'group')
                <tr class="bg-surface-2"><td class="num text-ink-3">{{ $e['row'] }}</td><td><span class="badge badge-accent">Nhóm</span></td><td colspan="17" class="font-semibold">{{ $e['values']['name'] }}</td></tr>
            @elseif ($e['type'] === 'header')
                <tr class="opacity-60"><td class="num text-ink-3">{{ $e['row'] }}</td><td><span class="badge">Tiêu đề lặp</span></td><td colspan="17" class="text-ink-3">bỏ qua</td></tr>
            @else
                @php($v = $e['values'])
                <tr>
                    <td class="num text-ink-3">{{ $e['row'] }}</td>
                    <td><span class="badge badge-success">Dữ liệu</span></td>
                    <td class="num">{{ $v['stt'] }}</td>
                    @foreach (['channel', 'work_group', 'business'] as $f)
                        <td>{{ $v[$f] }}@if (in_array($f, $v['carried'] ?? [], true))<span class="text-ink-3" title="Lấy theo dòng trên (ô gộp)"> ↑</span>@endif</td>
                    @endforeach
                    <td class="max-w-[280px]">{{ \Illuminate\Support\Str::limit($v['task'], 90) }}</td>
                    <td>{{ $v['priority'] }}</td>
                    <td class="whitespace-nowrap">{{ $fmt($v['plan_start']) }}</td><td class="whitespace-nowrap">{{ $fmt($v['plan_end']) }}</td>
                    <td class="text-right num">{{ $v['plan_kpi'] ?? $v['plan_kpi_text'] }}</td>
                    <td class="whitespace-nowrap">{{ $fmt($v['actual_start']) }}</td><td class="whitespace-nowrap">{{ $fmt($v['actual_end']) }}</td>
                    <td class="text-right num">{{ $v['actual_kpi'] ?? $v['actual_kpi_text'] }}</td>
                    <td class="text-right num {{ ($v['start_delay_days'] ?? 0) > 0 ? 'text-danger' : '' }}">{{ $v['start_delay_days'] }}</td>
                    <td class="text-right num {{ ($v['end_delay_days'] ?? 0) > 0 ? 'text-danger' : '' }}">{{ $v['end_delay_days'] }}</td>
                    <td class="text-right num">{{ $v['completion_percent'] !== null ? round($v['completion_percent']).'%' : '' }}</td>
                    <td class="whitespace-nowrap">{{ \App\Modules\Progress\Models\ProgressTask::STATUSES[$v['status']] }}</td>
                </tr>
                @if ($e['warnings'])
                    <tr><td></td><td colspan="18" class="text-xs text-warning pt-0">{{ implode(' · ', $e['warnings']) }}</td></tr>
                @endif
            @endif
        @empty
            <tr><td colspan="17" class="text-center text-ink-2 py-8">Không có dòng nào. Kiểm tra lại cách chọn cột.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="flex gap-2 mt-4">
    <a href="{{ route('progress.setup.index', ['file' => $source->id]) }}" class="btn"><i class="ti ti-arrow-left"></i>Sửa cách chọn cột</a>
    <form method="POST" action="{{ route('progress.setup.import', $source) }}">@csrf<button class="btn btn-primary"><i class="ti ti-database-import"></i>Nhập dữ liệu</button></form>
</div>
@endsection
