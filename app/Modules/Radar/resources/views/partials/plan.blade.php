@if ($plan->summary)<p class="text-[14px] mb-3 whitespace-pre-line">{{ $plan->summary }}</p>@endif
@if ($plan->pillars)
    <div class="flex flex-wrap gap-2 mb-4">
        @foreach ($plan->pillars as $pillar)
            <span class="badge badge-accent" title="{{ is_array($pillar) ? ($pillar['description'] ?? '') : '' }}">{{ is_array($pillar) ? ($pillar['name'] ?? '') : $pillar }}{{ is_array($pillar) && isset($pillar['share']) ? ' · '.$pillar['share'].'%' : '' }}</span>
        @endforeach
    </div>
@endif
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Ngày</th><th>Kênh</th><th>Trụ cột</th><th>Nội dung</th><th>Loại</th><th>Ghi chú</th></tr></thead>
        <tbody>
        @forelse ($days as $date => $items)
            @foreach ($items as $it)
                <tr>
                    @if ($loop->first)<td rowspan="{{ $items->count() }}" class="align-top whitespace-nowrap font-medium">{{ \Illuminate\Support\Carbon::parse($date)->locale('vi')->isoFormat('ddd DD/MM') }}</td>@endif
                    <td class="text-[13px]">{{ $it['channel'] ?? '' }}</td>
                    <td class="text-[13px] text-ink-2">{{ $it['pillar'] ?? '' }}</td>
                    <td class="text-[13px] font-medium max-w-[360px]">{{ $it['title'] ?? '' }}</td>
                    <td>@if (($it['type'] ?? '') === 'trend_slot')<span class="badge badge-warning">Ô trend</span>@else<span class="badge">Cố định</span>@endif</td>
                    <td class="text-[13px] text-ink-2 max-w-[300px]">{{ $it['notes'] ?? '' }}</td>
                </tr>
            @endforeach
        @empty
            <tr><td colspan="6" class="text-center text-ink-2 py-6">Kế hoạch chưa có mục nào.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
