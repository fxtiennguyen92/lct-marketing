@extends('radar::admin.layout', ['title' => 'Lần chạy'])
@section('radar')
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Bắt đầu</th><th>Trạng thái</th><th>Kích hoạt</th><th>Máy</th><th class="text-right">Bước</th><th class="text-right">Bản ghi</th><th class="text-right">Lời gọi AI</th><th class="text-right">Chi phí AI</th><th>Thời gian</th><th></th></tr></thead>
        <tbody>
        @forelse ($runs as $r)
            <tr>
                <td class="whitespace-nowrap">{{ $r->started_at->format('d/m/Y H:i') }}</td>
                <td><span class="badge badge-{{ $r->tone() }}">{{ $r->status }}</span></td>
                <td class="text-[13px]">{{ $r->trigger }}</td>
                <td class="text-[13px] text-ink-2">{{ $r->host }}</td>
                <td class="text-right num">{{ $r->steps_count }}</td>
                <td class="text-right num">{{ number_format((int) $r->records, 0, ',', '.') }}</td>
                <td class="text-right num">{{ $r->ai_calls_count }}</td>
                <td class="text-right num">{{ $r->cost ? '$'.number_format($r->cost, 3) : '—' }}</td>
                <td class="text-[13px] text-ink-2">{{ $r->finished_at ? $r->started_at->diffForHumans($r->finished_at, true) : 'đang chạy' }}</td>
                <td class="text-right"><a href="{{ route('radar.admin.runs.show', $r) }}" class="btn btn-ghost btn-sm">Chi tiết</a></td>
            </tr>
        @empty
            <tr><td colspan="10" class="text-center text-ink-2 py-10">Chưa có lần chạy nào.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $runs->links() }}</div>
@endsection
