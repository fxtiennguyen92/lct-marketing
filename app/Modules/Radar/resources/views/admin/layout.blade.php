@extends('layouts.app', ['title' => ($title ?? 'Radar').' · Radar'])
@section('content')
@php($sources = config('radar.sources'))
<div class="flex flex-wrap items-center gap-3 mb-4">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2"><i class="ti ti-radar text-accent"></i>Radar</h1>
        <p class="text-[13px] text-ink-2 mt-0.5">Khu vực vận hành: mọi dữ liệu radar thu về, của mọi ngành. Chỉ quản trị viên thấy.</p>
    </div>
    @unless (config('radar.customer_access'))
        <span class="badge badge-warning ml-auto" title="RADAR_CUSTOMER_ACCESS=false">Khách hàng chưa thấy Radar</span>
    @endunless
</div>

<nav class="flex gap-1 overflow-x-auto pb-2 mb-4 border-b border-line" aria-label="Radar">
    @php($tab = fn ($route, $params = []) => request()->routeIs($route) && (empty($params) || request()->route('source') === ($params['source'] ?? null)))
    <a href="{{ route('radar.admin.overview') }}" class="nav-link shrink-0" @if($tab('radar.admin.overview')) aria-current="page" @endif><i class="ti ti-gauge"></i>Tổng quan</a>
    @foreach ($sources as $key => $s)
        <a href="{{ route('radar.admin.raw', $key) }}" class="nav-link shrink-0" @if(request()->routeIs('radar.admin.raw*') && (request()->route('source') === $key || (isset($item) && $item->source === $key))) aria-current="page" @endif><i class="ti {{ $s['icon'] ?? 'ti-database' }}"></i>{{ $s['label'] }}</a>
    @endforeach
    <span class="w-px bg-line mx-1 shrink-0"></span>
    <a href="{{ route('radar.admin.trends') }}" class="nav-link shrink-0" @if($tab('radar.admin.trends*')) aria-current="page" @endif><i class="ti ti-trending-up"></i>Trend</a>
    <a href="{{ route('radar.admin.scores') }}" class="nav-link shrink-0" @if($tab('radar.admin.scores')) aria-current="page" @endif><i class="ti ti-target-arrow"></i>Chấm điểm</a>
    <a href="{{ route('radar.admin.ideas') }}" class="nav-link shrink-0" @if($tab('radar.admin.ideas')) aria-current="page" @endif><i class="ti ti-bulb"></i>Ý tưởng</a>
    <a href="{{ route('radar.admin.plans') }}" class="nav-link shrink-0" @if($tab('radar.admin.plans*')) aria-current="page" @endif><i class="ti ti-calendar"></i>Kế hoạch</a>
    <span class="w-px bg-line mx-1 shrink-0"></span>
    <a href="{{ route('radar.admin.runs') }}" class="nav-link shrink-0" @if($tab('radar.admin.runs*')) aria-current="page" @endif><i class="ti ti-history"></i>Lần chạy</a>
    <a href="{{ route('radar.admin.ai-calls') }}" class="nav-link shrink-0" @if($tab('radar.admin.ai-calls*')) aria-current="page" @endif><i class="ti ti-sparkles"></i>Nhật ký AI</a>
    <a href="{{ route('radar.admin.lab') }}" class="nav-link shrink-0" @if($tab('radar.admin.lab')) aria-current="page" @endif><i class="ti ti-flask"></i>Thử nghiệm</a>
    <a href="{{ route('radar.admin.config') }}" class="nav-link shrink-0" @if($tab('radar.admin.config') || $tab('radar.admin.industries.*') || $tab('radar.admin.companies.*')) aria-current="page" @endif><i class="ti ti-adjustments"></i>Cấu hình</a>
</nav>

@include('partials.flash')
@yield('radar')
@endsection
