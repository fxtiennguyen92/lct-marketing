<table class="table">
    <thead><tr><th>Lúc</th><th>Mục đích</th><th>Model</th><th>Công ty</th><th class="text-right">Token vào</th><th class="text-right">Token ra</th><th class="text-right">Cache</th><th class="text-right">Chi phí</th><th class="text-right">Thời gian</th><th>Trạng thái</th><th></th></tr></thead>
    <tbody>
    @forelse ($calls as $c)
        <tr>
            <td class="whitespace-nowrap text-[13px]">{{ $c->called_at->format('d/m H:i') }}</td>
            <td class="text-[13px]">{{ $c->purpose }}@if ($c->batch) <span class="badge">batch</span>@endif @if ($c->origin === 'web') <span class="badge badge-accent">web</span>@endif</td>
            <td class="text-[13px] text-ink-2">{{ $c->model }}</td>
            <td class="text-[13px]">{{ $c->company?->name ?? '—' }}</td>
            <td class="text-right num">{{ number_format($c->input_tokens, 0, ',', '.') }}</td>
            <td class="text-right num">{{ number_format($c->output_tokens, 0, ',', '.') }}</td>
            <td class="text-right num text-ink-2">{{ $c->cache_read_tokens ? number_format($c->cache_read_tokens, 0, ',', '.') : '' }}</td>
            <td class="text-right num">{{ $c->cost_usd !== null ? '$'.number_format($c->cost_usd, 4) : '—' }}</td>
            <td class="text-right num text-ink-2">{{ $c->duration_ms ? number_format($c->duration_ms / 1000, 1).'s' : '' }}</td>
            <td>@if ($c->status === 'ok')<span class="badge badge-success">ok</span>@else<span class="badge badge-danger" title="{{ $c->error }}">{{ $c->status }}</span>@endif</td>
            <td class="text-right"><a href="{{ route('radar.admin.ai-calls.show', $c) }}" class="btn btn-ghost btn-sm">Prompt</a></td>
        </tr>
    @empty
        <tr><td colspan="11" class="text-center text-ink-2 py-6">Chưa có lời gọi AI.</td></tr>
    @endforelse
    </tbody>
</table>
