@extends('radar::admin.layout', ['title' => $item->title ?: $item->external_key])
@section('radar')
@php($def = config("radar.sources.{$item->source}"))
<a href="{{ route('radar.admin.raw', [$item->source, 'kind' => $item->kind]) }}" class="text-[13px] text-ink-2 hover:underline"><i class="ti ti-arrow-left"></i> {{ $def['label'] ?? $item->source }} · {{ $def['kinds'][$item->kind]['label'] ?? $item->kind }}</a>
<h2 class="text-lg font-semibold mt-2">{{ $item->title ?: $item->external_key }}</h2>
<p class="text-[13px] text-ink-2 mb-4">Khoá <code>{{ $item->external_key }}</code> · thu lúc {{ $item->collected_at->format('d/m/Y H:i') }} · {{ $item->industry?->name ?? 'không gắn ngành' }}</p>

<div class="grid lg:grid-cols-2 gap-5">
    <div class="space-y-5">
        @if ($series)
            <section class="card p-4">
                <h3 class="font-semibold text-[14px] mb-2">Diễn biến theo nguồn</h3>
                <div class="h-64" x-data="radarChart(@js($series))"></div>
            </section>
        @endif
        @if ($history->count() > 1)
            <section class="card p-4">
                <h3 class="font-semibold text-[14px] mb-2">Chỉ số qua các lần thu</h3>
                <div class="h-56" x-data="radarChart(@js($history->filter(fn ($h) => $h->metric !== null)->map(fn ($h) => ['date' => $h->collected_date->toDateString(), 'value' => $h->metric])->values()))"></div>
            </section>
        @endif
        @if ($trends->isNotEmpty())
            <section class="card p-4">
                <h3 class="font-semibold text-[14px] mb-2">Thuộc trend</h3>
                <ul class="text-[13px] space-y-1">@foreach ($trends as $t)<li><a class="text-accent hover:underline" href="{{ route('radar.admin.trends.show', $t) }}">{{ $t->label }}</a> @include('radar::partials.stage', ['trend' => $t])</li>@endforeach</ul>
            </section>
        @endif
    </div>
    <section class="card p-4 min-w-0">
        <h3 class="font-semibold text-[14px] mb-2">Dữ liệu gốc (payload)</h3>
        <pre class="text-xs bg-surface-2 rounded-md p-3 overflow-auto max-h-[70vh] whitespace-pre-wrap break-all">{{ json_encode($item->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
    </section>
</div>
@endsection
