@extends('layouts.company', ['title' => 'Trend cho bạn'])
@section('page')
@include('radar::company.header', ['heading' => 'Trend cho bạn', 'sub' => 'Trend radar chấm phù hợp nhất với doanh nghiệp, kèm hạn nên đăng. Bấm Dùng / Bỏ qua để lần sau radar đề xuất sát hơn.'])

<section class="card overflow-x-auto">
    <header class="px-4 py-3 border-b border-line flex items-center">
        <h2 class="font-semibold text-[14px]">{{ $scores->count() }} trend</h2>
        <a href="{{ route('radar.company.trends', ['all' => request()->boolean('all') ? null : 1]) }}" class="text-xs text-accent hover:underline ml-auto">{{ request()->boolean('all') ? 'Ẩn trend đã bỏ qua' : 'Hiện cả trend đã bỏ qua' }}</a>
    </header>
    <table class="table">
        <thead><tr><th>Trend</th><th>Giai đoạn</th><th>Hạn đăng</th><th class="text-right">Điểm</th><th></th></tr></thead>
        <tbody>
        @forelse ($scores as $s)
            <tr class="{{ in_array($s->status, ['skipped', 'irrelevant']) ? 'opacity-50' : '' }}">
                <td class="max-w-[420px]"><div class="font-medium">{{ $s->trend->label }}</div><div class="text-xs text-ink-3">{{ $s->ai_reason }}</div>@if ($s->ai_risk)<div class="text-xs text-warning">Lưu ý: {{ $s->ai_risk }}</div>@endif</td>
                <td>@include('radar::partials.stage', ['trend' => $s->trend])</td>
                <td class="text-[13px] whitespace-nowrap">{{ $s->trend->post_before?->format('d/m') ?? '—' }}</td>
                <td class="text-right num font-semibold">{{ $s->final_score !== null ? round($s->final_score * 100) : '—' }}</td>
                <td class="text-right whitespace-nowrap">
                    @foreach (['used' => ['ti-check', 'Dùng'], 'skipped' => ['ti-player-skip-forward', 'Bỏ qua'], 'irrelevant' => ['ti-ban', 'Không liên quan']] as $st => [$icon, $label])
                        <form method="POST" action="{{ route('radar.company.feedback', $s) }}" class="inline">@csrf<input type="hidden" name="status" value="{{ $s->status === $st ? 'new' : $st }}">
                            <button class="btn btn-ghost btn-icon btn-sm {{ $s->status === $st ? 'text-accent' : '' }}" title="{{ $label }}"><i class="ti {{ $icon }}"></i></button></form>
                    @endforeach
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="text-center text-ink-2 py-10">Chưa có trend được chấm cho công ty này.</td></tr>
        @endforelse
        </tbody>
    </table>
</section>
@endsection
