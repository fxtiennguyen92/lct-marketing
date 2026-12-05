@extends('radar::admin.layout', ['title' => 'Kế hoạch'])
@section('radar')
<p class="text-[13px] text-ink-2 mb-3">Kế hoạch tháng do radar lập (thường vào cuối tháng trước): phần khung cố định và các ô dành cho trend được điền dần trong tháng.</p>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Công ty</th><th>Tháng</th><th class="text-right">Số bài</th><th class="text-right">Ô trend</th><th class="text-right">Ý tưởng gắn</th><th>Cập nhật</th><th></th></tr></thead>
        <tbody>
        @forelse ($plans as $p)
            @php($items = collect($p->items ?? []))
            <tr>
                <td class="font-medium">{{ $p->company?->name }}</td>
                <td>{{ $p->month->format('m/Y') }}</td>
                <td class="text-right num">{{ $items->count() }}</td>
                <td class="text-right num">{{ $items->where('type', 'trend_slot')->count() }}</td>
                <td class="text-right num">{{ $p->ideas_count }}</td>
                <td class="text-[13px] text-ink-2">{{ $p->updated_at->format('d/m H:i') }}</td>
                <td class="text-right"><a href="{{ route('radar.admin.plans.show', $p) }}" class="btn btn-ghost btn-sm">Xem</a></td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-ink-2 py-10">Chưa có kế hoạch. Gửi lệnh "Lập kế hoạch tháng" ở trang Thử nghiệm hoặc đợi radar tự lập vào cuối tháng.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $plans->links() }}</div>
@endsection
