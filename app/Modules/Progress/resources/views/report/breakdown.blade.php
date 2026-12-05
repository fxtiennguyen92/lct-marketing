{{-- Bảng thống kê theo Kênh / Nghiệp vụ. Bấm vào dòng → trang chi tiết lọc theo dòng đó. --}}
@php($empty = \App\Modules\Progress\Support\Report::EMPTY[$field])
<section class="card overflow-x-auto">
    <header class="px-4 py-3 border-b border-line flex flex-wrap items-center gap-3">
        <h2 class="font-semibold text-[14px]">{{ $title }}</h2>
        <span class="text-xs text-ink-3">Bấm vào một dòng để xem chi tiết</span>
        <span class="text-xs text-ink-3 ml-auto flex items-center gap-3"><span class="inline-flex items-center gap-1"><i class="inline-block w-2 h-2 rounded-full bg-success"></i>Hoàn tất</span><span class="inline-flex items-center gap-1"><i class="inline-block w-2 h-2 rounded-full bg-accent"></i>Đang thực hiện</span><span class="inline-flex items-center gap-1"><i class="inline-block w-2 h-2 rounded-full bg-surface-3"></i>Chưa thực hiện</span></span>
    </header>
    <table class="table">
        <thead><tr><th>{{ $label }}</th><th class="text-right">Task</th><th class="w-40">Trạng thái</th><th class="text-right">Chưa thực hiện</th><th class="text-right">Đang thực hiện</th><th class="text-right">Hoàn tất</th><th class="text-right">Bắt đầu chậm</th><th class="text-right">Hoàn thành chậm</th><th class="text-right">TB trễ HT</th><th class="text-right">% KPI TB</th></tr></thead>
        <tbody>
        @foreach ($rows as $value => $s)
            @php($v = $value === '' ? '__none__' : $value)
            @php($url = $detail([$field => $v]))
            <tr class="cursor-pointer" onclick="if (!event.target.closest('a')) location.href = this.dataset.href" data-href="{{ $url }}">
                <td class="font-medium"><a class="hover:underline {{ $value === '' ? 'text-ink-3 font-normal' : '' }}" href="{{ $url }}">{{ $value === '' ? $empty : $value }}</a></td>
                <td class="text-right num">{{ $s['total'] }}</td>
                <td>@include('progress::report.bar', ['s' => $s])</td>
                <td class="text-right num"><a class="hover:underline" href="{{ $detail([$field => $v, 'status' => 'not_started']) }}">{{ $s['not_started_pct'] }}%</a></td>
                <td class="text-right num"><a class="hover:underline" href="{{ $detail([$field => $v, 'status' => 'in_progress']) }}">{{ $s['in_progress_pct'] }}%</a></td>
                <td class="text-right num"><a class="hover:underline" href="{{ $detail([$field => $v, 'status' => 'done']) }}">{{ $s['done_pct'] }}%</a></td>
                <td class="text-right num"><a class="hover:underline {{ $s['start_late'] ? 'text-warning' : '' }}" href="{{ $detail([$field => $v, 'status' => 'start_late']) }}">{{ $s['start_late'] }}</a> <span class="text-ink-3 text-xs">({{ $s['start_late_pct'] }}%)</span></td>
                <td class="text-right num"><a class="hover:underline {{ $s['end_late'] ? 'text-danger' : '' }}" href="{{ $detail([$field => $v, 'status' => 'end_late']) }}">{{ $s['end_late'] }}</a> <span class="text-ink-3 text-xs">({{ $s['end_late_pct'] }}%)</span></td>
                <td class="text-right num">{{ $s['avg_end_delay'] !== null ? $s['avg_end_delay'].' ngày' : '—' }}</td>
                <td class="text-right num">{{ $s['avg_completion'] !== null ? $s['avg_completion'].'%' : '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</section>
