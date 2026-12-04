@extends('radar::admin.layout', ['title' => 'Chấm điểm'])
@section('radar')
<p class="text-[13px] text-ink-2 mb-3">Điểm của từng trend cho từng công ty, qua 3 bước: lọc bằng luật → mức tương đồng với hồ sơ → AI đánh giá. Điểm cuối 0–1.</p>
@if ($companies->isEmpty())
    <div class="card p-8 text-center text-ink-2">Chưa có công ty nào bật Radar. Bật ở <a class="text-accent hover:underline" href="{{ route('radar.admin.config') }}">Cấu hình</a>.</div>
@else
<form method="GET" class="flex flex-wrap items-end gap-2 mb-4">
    <div><label class="label">Công ty</label><select class="select min-w-[220px]" name="company_id">@foreach ($companies as $c)<option value="{{ $c->id }}" @selected($companyId == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div><label class="label">Phản hồi</label><select class="select" name="status"><option value="">Tất cả</option>@foreach (\App\Modules\Radar\Models\Score::STATUSES as $k => $v)<option value="{{ $k }}" @selected(($filters['status'] ?? '') === $k)>{{ $v }}</option>@endforeach</select></div>
    <label class="flex items-center gap-1.5 text-[13px] h-9"><input type="checkbox" name="all" value="1" @checked($filters['all'] ?? false)>Hiện cả trend bị luật loại</label>
    <button class="btn">Xem</button>
</form>
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Trend</th><th>Giai đoạn</th><th>Luật</th><th class="text-right">Tương đồng</th><th class="text-right">Điểm nền</th><th class="text-right">AI</th><th class="text-right">Cuối</th><th>Lý do của AI</th><th>Rủi ro</th><th>Phản hồi</th></tr></thead>
        <tbody>
        @forelse ($scores as $s)
            <tr class="{{ $s->rule_pass ? '' : 'opacity-60' }}">
                <td class="font-medium max-w-[260px]"><a href="{{ route('radar.admin.trends.show', $s->trend) }}" class="hover:underline">{{ $s->trend->label }}</a><div class="text-xs text-ink-3">{{ $s->trend->kind }} · {{ $s->trend->industry?->name ?? 'chung' }}</div></td>
                <td>@include('radar::partials.stage', ['trend' => $s->trend])</td>
                <td>@if ($s->rule_pass)<span class="badge badge-success">Qua</span>@else<span class="badge badge-danger">Loại</span>@endif @if ($s->rule_note)<div class="text-xs text-ink-3">{{ $s->rule_note }}</div>@endif</td>
                <td class="text-right num">@include('radar::partials.num', ['value' => $s->similarity])</td>
                <td class="text-right num">@include('radar::partials.num', ['value' => $s->base_score])</td>
                <td class="text-right num">@include('radar::partials.num', ['value' => $s->ai_score])</td>
                <td class="text-right num font-semibold">@include('radar::partials.num', ['value' => $s->final_score])</td>
                <td class="text-[13px] text-ink-2 max-w-[320px]">{{ $s->ai_reason ?? '—' }}</td>
                <td class="text-[13px] text-warning max-w-[180px]">{{ $s->ai_risk }}</td>
                <td class="text-[13px]">{{ \App\Modules\Radar\Models\Score::STATUSES[$s->status] ?? $s->status }}</td>
            </tr>
        @empty
            <tr><td colspan="10" class="text-center text-ink-2 py-10">Chưa có điểm cho công ty này.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $scores->links() }}</div>
@endif
@endsection
