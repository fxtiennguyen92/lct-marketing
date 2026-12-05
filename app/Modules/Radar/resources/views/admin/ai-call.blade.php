@extends('radar::admin.layout', ['title' => 'Lời gọi AI'])
@section('radar')
<a href="{{ route('radar.admin.ai-calls') }}" class="text-[13px] text-ink-2 hover:underline"><i class="ti ti-arrow-left"></i> Nhật ký AI</a>
<h2 class="text-lg font-semibold mt-2">{{ $call->purpose }} · {{ $call->model }}</h2>
<p class="text-[13px] text-ink-2 mb-4">{{ $call->called_at->format('d/m/Y H:i:s') }} · {{ $call->origin }}{{ $call->batch ? ' · batch' : '' }} · {{ $call->company?->name ?? 'không gắn công ty' }}
    · {{ number_format($call->input_tokens, 0, ',', '.') }} token vào / {{ number_format($call->output_tokens, 0, ',', '.') }} token ra
    @if ($call->cache_read_tokens) · {{ number_format($call->cache_read_tokens, 0, ',', '.') }} token đọc cache @endif
    · {{ $call->cost_usd !== null ? '$'.number_format($call->cost_usd, 4) : 'chưa có giá' }}
    @if ($call->run) · <a class="text-accent hover:underline" href="{{ route('radar.admin.runs.show', $call->run) }}">lần chạy {{ $call->run->started_at->format('d/m H:i') }}</a>@endif</p>
@if ($call->error)<div class="mb-4 rounded-md px-3 py-2.5 text-[13px] bg-danger-soft">{{ $call->error }}</div>@endif
<div class="grid lg:grid-cols-2 gap-5">
    <section class="card p-4 min-w-0"><h3 class="font-semibold text-[14px] mb-2">Prompt</h3><pre class="text-xs bg-surface-2 rounded-md p-3 overflow-auto max-h-[75vh] whitespace-pre-wrap break-words">{{ $call->prompt }}</pre></section>
    <section class="card p-4 min-w-0"><h3 class="font-semibold text-[14px] mb-2">Kết quả</h3><pre class="text-xs bg-surface-2 rounded-md p-3 overflow-auto max-h-[75vh] whitespace-pre-wrap break-words">{{ $call->response }}</pre></section>
</div>
@endsection
