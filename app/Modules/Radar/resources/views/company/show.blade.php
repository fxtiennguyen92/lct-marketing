@extends('layouts.app', ['title' => 'Radar'])
@section('content')
<div class="flex flex-wrap items-center gap-3 mb-5">
    <div>
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2"><i class="ti ti-radar text-accent"></i>Radar · {{ $company->name }}</h1>
        <p class="text-[13px] text-ink-2 mt-0.5">Trend phù hợp với doanh nghiệp, ý tưởng nội dung làm được ngay và kế hoạch tháng.</p>
    </div>
    @if (auth()->user()->isAdmin())
        <div class="ml-auto flex gap-2">
            @unless ($enabled)<span class="badge badge-warning">Công ty chưa bật Radar</span>@endunless
            <a href="{{ route('radar.admin.companies.edit', $company) }}" class="btn btn-ghost btn-sm"><i class="ti ti-adjustments"></i>Hồ sơ</a>
            <a href="{{ route('radar.admin.overview') }}" class="btn btn-ghost btn-sm"><i class="ti ti-radar"></i>Vận hành</a>
        </div>
    @endif
</div>
@include('partials.flash')

<div class="grid xl:grid-cols-[1.1fr_1fr] gap-5">
    <section class="card overflow-x-auto self-start">
        <header class="px-4 py-3 border-b border-line flex items-center">
            <h2 class="font-semibold text-[14px]">Trend dành cho bạn</h2>
            <a href="{{ route('radar.company.show', ['all' => request()->boolean('all') ? null : 1]) }}" class="text-xs text-accent hover:underline ml-auto">{{ request()->boolean('all') ? 'Ẩn trend đã bỏ qua' : 'Hiện cả trend đã bỏ qua' }}</a>
        </header>
        <table class="table">
            <thead><tr><th>Trend</th><th>Giai đoạn</th><th>Hạn đăng</th><th class="text-right">Điểm</th><th></th></tr></thead>
            <tbody>
            @forelse ($scores as $s)
                <tr class="{{ in_array($s->status, ['skipped', 'irrelevant']) ? 'opacity-50' : '' }}">
                    <td class="max-w-[320px]"><div class="font-medium">{{ $s->trend->label }}</div><div class="text-xs text-ink-3">{{ $s->ai_reason }}</div>@if ($s->ai_risk)<div class="text-xs text-warning">Lưu ý: {{ $s->ai_risk }}</div>@endif</td>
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

    <div class="space-y-4">
        <h2 class="font-semibold text-[14px]">Ý tưởng nội dung</h2>
        @forelse ($ideas as $idea)
            @include('radar::partials.idea-card', ['idea' => $idea, 'actions' => true, 'canRewrite' => $canRewrite])
        @empty
            <div class="card p-8 text-center text-ink-2 text-[13px]">Chưa có ý tưởng.</div>
        @endforelse
    </div>
</div>

@foreach (['Kế hoạch tháng này' => $plan, 'Kế hoạch tháng sau' => $nextPlan] as $title => $p)
    @if ($p)
        <section class="mt-6">
            <h2 class="font-semibold text-[14px] mb-2">{{ $title }} ({{ $p->month->format('m/Y') }})</h2>
            @include('radar::partials.plan', ['plan' => $p, 'days' => collect($p->items ?? [])->sortBy('date')->groupBy('date')])
        </section>
    @endif
@endforeach
@endsection
