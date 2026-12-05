@extends('radar::admin.layout', ['title' => 'Lần chạy '.$run->started_at->format('d/m H:i')])
@section('radar')
<a href="{{ route('radar.admin.runs') }}" class="text-[13px] text-ink-2 hover:underline"><i class="ti ti-arrow-left"></i> Lần chạy</a>
<div class="flex flex-wrap items-center gap-2 mt-2 mb-1">
    <h2 class="text-lg font-semibold">Lần chạy {{ $run->started_at->format('d/m/Y H:i') }}</h2>
    <span class="badge badge-{{ $run->tone() }}">{{ $run->status }}</span>
</div>
<p class="text-[13px] text-ink-2 mb-4"><code>{{ $run->uuid }}</code> · {{ $run->trigger }} · {{ $run->host }} · kết thúc {{ $run->finished_at?->format('d/m H:i') ?? 'chưa' }}</p>
@if ($run->error)<div class="mb-4 rounded-md px-3 py-2.5 text-[13px] bg-danger-soft whitespace-pre-line">{{ $run->error }}</div>@endif

<div class="grid lg:grid-cols-[1.4fr_1fr] gap-5">
    <section class="card overflow-x-auto">
        <header class="px-4 py-3 border-b border-line"><h3 class="font-semibold text-[14px]">Các bước</h3></header>
        <table class="table">
            <thead><tr><th>Bước</th><th>Trạng thái</th><th class="text-right">Bản ghi</th><th>Thời gian</th><th>Lỗi / ghi chú</th></tr></thead>
            <tbody>
            @forelse ($run->steps as $s)
                <tr>
                    <td class="font-medium">{{ $s->step }}</td>
                    <td><span class="badge {{ ['ok' => 'badge-success', 'success' => 'badge-success', 'error' => 'badge-danger', 'failed' => 'badge-danger', 'skipped' => ''][$s->status] ?? 'badge-accent' }}">{{ $s->status }}</span></td>
                    <td class="text-right num">{{ number_format($s->records, 0, ',', '.') }}</td>
                    <td class="text-[13px] text-ink-2 whitespace-nowrap">{{ $s->started_at && $s->finished_at ? $s->started_at->diffInSeconds($s->finished_at, true).' giây' : '' }}</td>
                    <td class="text-[13px] max-w-[420px]">@if ($s->error)<span class="text-danger whitespace-pre-line">{{ \Illuminate\Support\Str::limit($s->error, 600) }}</span>@endif @if ($s->meta)<details><summary class="text-ink-3 cursor-pointer text-xs">chi tiết</summary><pre class="text-xs whitespace-pre-wrap break-all">{{ json_encode($s->meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></details>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-center text-ink-2 py-6">Không có bước nào.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    <div class="space-y-5">
        <section class="card p-4">
            <h3 class="font-semibold text-[14px] mb-2">Dữ liệu thô trong lần chạy</h3>
            <ul class="text-[13px] space-y-1">
                @forelse ($rawCounts as $c)
                    <li class="flex"><a class="hover:underline" href="{{ route('radar.admin.raw', [$c->source, 'kind' => $c->kind]) }}">{{ config("radar.sources.{$c->source}.label", $c->source) }} · {{ config("radar.sources.{$c->source}.kinds.{$c->kind}.label", $c->kind) }}</a><span class="ml-auto num">{{ number_format($c->total, 0, ',', '.') }}</span></li>
                @empty <li class="text-ink-3">Không có.</li> @endforelse
            </ul>
        </section>
        @if ($run->summary)
            <section class="card p-4 min-w-0"><h3 class="font-semibold text-[14px] mb-2">Tóm tắt</h3><pre class="text-xs bg-surface-2 rounded-md p-3 overflow-auto max-h-80 whitespace-pre-wrap">{{ json_encode($run->summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></section>
        @endif
    </div>
</div>

<section class="card overflow-x-auto mt-5">
    <header class="px-4 py-3 border-b border-line"><h3 class="font-semibold text-[14px]">Lời gọi AI ({{ $calls->count() }})</h3></header>
    @include('radar::admin.partials-ai-table', ['calls' => $calls])
</section>
@endsection
