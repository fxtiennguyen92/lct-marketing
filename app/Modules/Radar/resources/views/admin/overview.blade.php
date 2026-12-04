@extends('radar::admin.layout', ['title' => 'Tổng quan'])
@section('radar')
<div class="grid lg:grid-cols-4 sm:grid-cols-2 gap-3 mb-5">
    <div class="card p-4 {{ $health['stale'] ? 'ring-1 ring-danger' : '' }}">
        <div class="text-xs text-ink-2">Tín hiệu từ radar</div>
        <div class="mt-1 font-semibold {{ $health['stale'] ? 'text-danger' : '' }}">{{ $health['stale'] ? 'Mất tín hiệu' : ($health['last_run'] ? 'Bình thường' : 'Chưa có lần chạy') }}</div>
        <div class="text-xs text-ink-3 mt-1">{{ $health['message'] }}</div>
    </div>
    <div class="card p-4">
        <div class="text-xs text-ink-2">Công ty đã bật Radar</div>
        <div class="mt-1 text-2xl font-semibold num">{{ $companyCount }}</div>
        <a href="{{ route('radar.admin.config') }}" class="text-xs text-accent hover:underline">Quản lý</a>
    </div>
    <div class="card p-4">
        <div class="text-xs text-ink-2">Trend đang theo dõi</div>
        <div class="mt-1 text-2xl font-semibold num">{{ $stages->sum() }}</div>
        <div class="text-xs text-ink-3 mt-1 flex flex-wrap gap-x-2">
            @foreach (\App\Modules\Radar\Models\Trend::STAGES as $k => $s)
                @if ($stages[$k] ?? 0)<a class="hover:underline" href="{{ route('radar.admin.trends', ['stage' => $k]) }}">{{ $s['label'] }}: {{ $stages[$k] }}</a>@endif
            @endforeach
        </div>
    </div>
    <div class="card p-4">
        <div class="text-xs text-ink-2">AI tháng này</div>
        <div class="mt-1 text-2xl font-semibold num">{{ $monthCost > 0 ? '$'.number_format($monthCost, 2) : $monthCalls.' lượt' }}</div>
        <a href="{{ route('radar.admin.ai-calls') }}" class="text-xs text-accent hover:underline">{{ $monthCalls }} lời gọi · xem nhật ký</a>
    </div>
</div>

<div class="grid lg:grid-cols-[1.4fr_1fr] gap-5">
    <section class="card overflow-x-auto">
        <header class="px-4 py-3 border-b border-line flex items-center"><h2 class="font-semibold text-[14px]">Dữ liệu thô theo nguồn</h2><span class="text-xs text-ink-3 ml-auto">Lưu trên web {{ config('radar.raw_retention_days') }} ngày</span></header>
        <table class="table">
            <thead><tr><th>Nguồn</th><th>Loại</th><th class="text-right">Bản ghi</th><th class="text-right">7 ngày</th><th>Thu gần nhất</th></tr></thead>
            <tbody>
            @foreach (config('radar.sources') as $key => $def)
                @php($stats = $rawStats[$key] ?? collect())
                <tr>
                    <td class="font-medium"><a href="{{ route('radar.admin.raw', $key) }}" class="hover:underline"><i class="ti {{ $def['icon'] ?? 'ti-database' }} text-ink-3"></i> {{ $def['label'] }}</a></td>
                    <td class="text-ink-2 text-[13px]">
                        @forelse ($stats as $s)
                            <a href="{{ route('radar.admin.raw', [$key, 'kind' => $s->kind]) }}" class="hover:underline">{{ $def['kinds'][$s->kind]['label'] ?? $s->kind }}</a>@if (! $loop->last), @endif
                        @empty <span class="text-ink-3">chưa có dữ liệu</span> @endforelse
                    </td>
                    <td class="text-right num">{{ number_format($stats->sum('total'), 0, ',', '.') }}</td>
                    <td class="text-right num">{{ number_format($rawWeek[$key] ?? 0, 0, ',', '.') }}</td>
                    <td class="text-ink-2 text-[13px] whitespace-nowrap">{{ $stats->max('last_at') ? \Illuminate\Support\Carbon::parse($stats->max('last_at'))->format('d/m H:i') : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>

    <div class="space-y-5">
        <section class="card">
            <header class="px-4 py-3 border-b border-line flex items-center gap-2">
                <h2 class="font-semibold text-[14px]">Lần chạy gần đây</h2>
                <a href="{{ route('radar.admin.runs') }}" class="text-xs text-accent hover:underline ml-auto">Tất cả</a>
            </header>
            <ul class="divide-y divide-line">
                @forelse ($runs as $run)
                    <li class="px-4 py-2.5 flex items-center gap-3 text-[13px]">
                        <span class="badge badge-{{ $run->tone() }}">{{ $run->status }}</span>
                        <a href="{{ route('radar.admin.runs.show', $run) }}" class="hover:underline">{{ $run->started_at->format('d/m H:i') }}</a>
                        <span class="text-ink-3">{{ $run->trigger }} · {{ $run->steps_count }} bước</span>
                        @php($mins = $run->finished_at ? (int) $run->started_at->diffInMinutes($run->finished_at, true) : null)
                        <span class="ml-auto text-ink-3">{{ $mins === null ? 'đang chạy' : ($mins < 1 ? '<1 phút' : $mins.' phút') }}</span>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-ink-2 text-[13px]">Radar chưa gửi lần chạy nào. Xem hướng dẫn cài đặt trong README của repo lct-marketing-radar.</li>
                @endforelse
            </ul>
        </section>

        <section class="card p-4">
            <h2 class="font-semibold text-[14px] mb-3">Gửi lệnh cho radar</h2>
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('radar.admin.commands.store') }}">@csrf<input type="hidden" name="type" value="run_all"><button class="btn btn-primary btn-sm"><i class="ti ti-player-play"></i>Chạy toàn bộ ngay</button></form>
                <form method="POST" action="{{ route('radar.admin.commands.store') }}">@csrf<input type="hidden" name="type" value="collect"><button class="btn btn-sm"><i class="ti ti-download"></i>Chỉ thu thập</button></form>
                <form method="POST" action="{{ route('radar.admin.commands.store') }}">@csrf<input type="hidden" name="type" value="pipeline"><button class="btn btn-sm"><i class="ti ti-adjustments-bolt"></i>Chỉ xử lý + AI</button></form>
                <a href="{{ route('radar.admin.lab') }}" class="btn btn-ghost btn-sm">Thêm tuỳ chọn</a>
            </div>
            @if ($commands->isNotEmpty())
                <ul class="mt-3 text-[13px] space-y-1">
                    @foreach ($commands as $c)
                        <li class="flex gap-2"><span class="badge {{ ['done' => 'badge-success', 'failed' => 'badge-danger', 'claimed' => 'badge-accent'][$c->status] ?? '' }}">{{ $c->status }}</span>{{ \App\Modules\Radar\Models\Command::TYPES[$c->type] ?? $c->type }}<span class="text-ink-3 ml-auto">{{ $c->created_at->format('d/m H:i') }}</span></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</div>
@endsection
