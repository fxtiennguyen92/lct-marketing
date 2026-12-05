@extends('radar::admin.layout', ['title' => 'Trend'])
@section('radar')
<p class="text-[13px] text-ink-2 mb-3">Trend sau khi radar gom và chuẩn hoá từ dữ liệu thô: tốc độ tăng, giai đoạn và hạn đăng nên dùng. Ẩn trend rác để radar không chấm điểm nữa, ghim trend hay để luôn được ưu tiên.</p>
<form method="GET" class="card p-3 mb-4 grid gap-2 sm:grid-cols-[1fr_auto_auto_auto_auto_auto_auto] items-end">
    <div><label class="label">Tìm</label><input class="input" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Tên trend, chủ đề…"></div>
    <div><label class="label">Ngành</label><select class="select" name="industry_id"><option value="">Tất cả</option><option value="none" @selected(($filters['industry_id'] ?? '') === 'none')>Không gắn ngành</option>@foreach ($industries as $i)<option value="{{ $i->id }}" @selected(($filters['industry_id'] ?? '') == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
    <div><label class="label">Loại</label><select class="select" name="kind"><option value="">Tất cả</option>@foreach ($kinds as $k)<option @selected(($filters['kind'] ?? '') === $k)>{{ $k }}</option>@endforeach</select></div>
    <div><label class="label">Giai đoạn</label><select class="select" name="stage"><option value="">Tất cả</option>@foreach (\App\Modules\Radar\Models\Trend::STAGES as $k => $s)<option value="{{ $k }}" @selected(($filters['stage'] ?? '') === $k)>{{ $s['label'] }}</option>@endforeach</select></div>
    <div><label class="label">Hiển thị</label><select class="select" name="hidden"><option value="visible">Đang hiện</option><option value="hidden" @selected(($filters['hidden'] ?? '') === 'hidden')>Đã ẩn</option><option value="all" @selected(($filters['hidden'] ?? '') === 'all')>Tất cả</option></select></div>
    <div><label class="label">Sắp xếp</label><select class="select" name="sort"><option value="velocity">Tăng nhanh</option><option value="new" @selected(($filters['sort'] ?? '') === 'new')>Mới xuất hiện</option><option value="recent" @selected(($filters['sort'] ?? '') === 'recent')>Mới cập nhật</option><option value="value" @selected(($filters['sort'] ?? '') === 'value')>Giá trị cao</option></select></div>
    <div class="flex gap-2"><button class="btn">Lọc</button><a class="btn btn-ghost" href="{{ route('radar.admin.trends.export', request()->query()) }}" title="Xuất CSV"><i class="ti ti-file-spreadsheet"></i></a></div>
</form>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Trend</th><th>Loại</th><th>Ngành</th><th>Giai đoạn</th><th class="text-right">Tốc độ tăng</th><th class="text-right">Giá trị</th><th>Hạn đăng</th><th>Nguồn</th><th>Thấy lần đầu</th><th></th></tr></thead>
        <tbody>
        @forelse ($trends as $t)
            <tr class="{{ $t->is_hidden ? 'opacity-50' : '' }}">
                <td class="font-medium max-w-[300px]"><a href="{{ route('radar.admin.trends.show', $t) }}" class="hover:underline">{{ $t->label }}</a>@if ($t->topic && \Illuminate\Support\Str::lower($t->topic) !== \Illuminate\Support\Str::lower(ltrim($t->label, '#♪ ')))<div class="text-xs text-ink-3">chủ đề: {{ $t->topic }}</div>@endif</td>
                <td class="text-ink-2 text-[13px]">{{ $t->kind }}</td>
                <td class="text-ink-2 text-[13px]">{{ $t->industry?->name ?? '—' }}</td>
                <td>@include('radar::partials.stage', ['trend' => $t])</td>
                <td class="text-right num {{ ($t->velocity ?? 0) > 0 ? 'text-success' : (($t->velocity ?? 0) < 0 ? 'text-danger' : '') }}">{{ $t->velocity !== null ? ($t->velocity > 0 ? '+' : '').round($t->velocity * 100).'%' : '—' }}</td>
                <td class="text-right num">@include('radar::partials.num', ['value' => $t->latest_value])</td>
                <td class="text-[13px] whitespace-nowrap">{{ $t->post_before?->format('d/m') ?? '—' }}</td>
                <td class="text-xs text-ink-2">{{ implode(', ', $t->sources ?? []) }}</td>
                <td class="text-[13px] text-ink-2 whitespace-nowrap">{{ $t->first_seen_at?->format('d/m') }}</td>
                <td class="text-right whitespace-nowrap">
                    <span x-data="radarToggle('{{ route('radar.admin.trends.update', $t) }}', 'is_pinned', @js($t->is_pinned))"><button type="button" class="btn btn-ghost btn-icon btn-sm" @click="toggle()" :title="value ? 'Bỏ ghim' : 'Ghim'"><i class="ti" :class="value ? 'ti-pinned-filled text-accent' : 'ti-pin'"></i></button></span>
                    <span x-data="radarToggle('{{ route('radar.admin.trends.update', $t) }}', 'is_hidden', @js($t->is_hidden))"><button type="button" class="btn btn-ghost btn-icon btn-sm" @click="toggle()" :title="value ? 'Hiện lại' : 'Ẩn'"><i class="ti" :class="value ? 'ti-eye-off text-danger' : 'ti-eye'"></i></button></span>
                </td>
            </tr>
        @empty
            <tr><td colspan="10" class="text-center text-ink-2 py-10">Chưa có trend. Radar tạo trend sau bước xử lý (lệnh <code>radar run</code> hoặc nút "Chỉ xử lý + AI").</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $trends->links() }}</div>
@endsection
