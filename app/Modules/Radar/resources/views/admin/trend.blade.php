@extends('radar::admin.layout', ['title' => $trend->label])
@section('radar')
<a href="{{ route('radar.admin.trends') }}" class="text-[13px] text-ink-2 hover:underline"><i class="ti ti-arrow-left"></i> Trend</a>
<div class="flex flex-wrap items-center gap-2 mt-2">
    <h2 class="text-lg font-semibold">{{ $trend->label }}</h2>
    @include('radar::partials.stage', ['trend' => $trend])
    @if ($trend->is_pinned)<span class="badge badge-accent">Đã ghim</span>@endif
    @if ($trend->is_hidden)<span class="badge badge-danger">Đã ẩn</span>@endif
</div>
<p class="text-[13px] text-ink-2 mb-4">Khoá <code>{{ $trend->key }}</code> · {{ $trend->kind }} · {{ $trend->industry?->name ?? 'không gắn ngành' }}{{ $trend->topic ? ' · chủ đề: '.$trend->topic : '' }} · nguồn: {{ implode(', ', $trend->sources ?? []) }}</p>

<div class="grid lg:grid-cols-[1.5fr_1fr] gap-5">
    <div class="space-y-5 min-w-0">
        <section class="card p-4">
            <div class="flex flex-wrap gap-x-6 gap-y-1 text-[13px] mb-3">
                <span>Tốc độ tăng: <b class="num">{{ $trend->velocity !== null ? round($trend->velocity * 100).'%' : '—' }}</b></span>
                <span>Giá trị gần nhất: <b class="num">@include('radar::partials.num', ['value' => $trend->latest_value])</b></span>
                <span>Hạn đăng: <b>{{ $trend->post_before?->format('d/m/Y') ?? '—' }}</b></span>
                <span>Thấy từ {{ $trend->first_seen_at?->format('d/m/Y') }} đến {{ $trend->last_seen_at?->format('d/m/Y') }}</span>
            </div>
            @if ($series)<div class="h-64" x-data="radarChart(@js($series))"></div>@else<p class="text-[13px] text-ink-3">Chưa có chuỗi số liệu.</p>@endif
        </section>

        <section class="card overflow-x-auto">
            <header class="px-4 py-3 border-b border-line"><h3 class="font-semibold text-[14px]">Điểm theo công ty</h3></header>
            <table class="table">
                <thead><tr><th>Công ty</th><th>Luật</th><th class="text-right">Tương đồng</th><th class="text-right">AI</th><th class="text-right">Cuối</th><th>Lý do</th><th>Phản hồi</th></tr></thead>
                <tbody>
                @forelse ($trend->scores->sortByDesc('final_score') as $s)
                    <tr>
                        <td class="font-medium">{{ $s->company?->name }}</td>
                        <td>@if ($s->rule_pass)<span class="badge badge-success">Qua</span>@else<span class="badge badge-danger" title="{{ $s->rule_note }}">Loại</span>@endif</td>
                        <td class="text-right num">@include('radar::partials.num', ['value' => $s->similarity])</td>
                        <td class="text-right num">@include('radar::partials.num', ['value' => $s->ai_score])</td>
                        <td class="text-right num font-semibold">@include('radar::partials.num', ['value' => $s->final_score])</td>
                        <td class="text-[13px] text-ink-2 max-w-[320px]">{{ $s->ai_reason ?: $s->rule_note }}</td>
                        <td class="text-[13px]">{{ \App\Modules\Radar\Models\Score::STATUSES[$s->status] ?? $s->status }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-ink-2 py-6">Chưa chấm cho công ty nào.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>

        <section class="card overflow-x-auto">
            <header class="px-4 py-3 border-b border-line"><h3 class="font-semibold text-[14px]">Dữ liệu thô tạo nên trend ({{ $rawItems->count() }})</h3></header>
            <table class="table">
                <thead><tr><th>Nguồn</th><th>Loại</th><th>Tiêu đề</th><th class="text-right">Chỉ số</th><th>Thu lúc</th></tr></thead>
                <tbody>
                @foreach ($rawItems as $r)
                    <tr><td class="text-[13px]">{{ config("radar.sources.{$r->source}.label", $r->source) }}</td><td class="text-[13px] text-ink-2">{{ $r->kind }}</td>
                        <td><a class="hover:underline" href="{{ route('radar.admin.raw.item', $r) }}">{{ $r->title ?: $r->external_key }}</a></td>
                        <td class="text-right num">@include('radar::partials.num', ['value' => $r->metric])</td><td class="text-[13px] text-ink-2">{{ $r->collected_at->format('d/m H:i') }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </section>
    </div>

    <div class="space-y-5">
        <section class="card p-4">
            <h3 class="font-semibold text-[14px] mb-3">Kiểm duyệt</h3>
            <form method="POST" action="{{ route('radar.admin.trends.update', $trend) }}" class="space-y-3">
                @csrf @method('PATCH')
                <input type="hidden" name="is_hidden" value="0"><input type="hidden" name="is_pinned" value="0">
                <label class="flex items-center gap-2 text-[13px]"><input type="checkbox" name="is_pinned" value="1" @checked($trend->is_pinned)>Ghim (luôn ưu tiên khi chấm điểm)</label>
                <label class="flex items-center gap-2 text-[13px]"><input type="checkbox" name="is_hidden" value="1" @checked($trend->is_hidden)>Ẩn (rác, nhạy cảm, không liên quan)</label>
                <div><label class="label">Ghi chú nội bộ</label><textarea name="admin_note" rows="3" class="input h-auto py-2">{{ $trend->admin_note }}</textarea></div>
                <button class="btn btn-primary btn-sm">Lưu</button>
            </form>
        </section>
        @if ($trend->meta)
            <section class="card p-4 min-w-0">
                <h3 class="font-semibold text-[14px] mb-2">Thông tin thêm</h3>
                <pre class="text-xs bg-surface-2 rounded-md p-3 overflow-auto max-h-80 whitespace-pre-wrap break-all">{{ json_encode($trend->meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
            </section>
        @endif
        @if ($ideas->isNotEmpty())
            <section class="card p-4">
                <h3 class="font-semibold text-[14px] mb-2">Ý tưởng từ trend này</h3>
                <ul class="text-[13px] space-y-1.5">@foreach ($ideas as $i)<li><b class="font-medium">{{ $i->title }}</b> <span class="text-ink-3">· {{ $i->company?->name }}</span></li>@endforeach</ul>
            </section>
        @endif
    </div>
</div>
@endsection
