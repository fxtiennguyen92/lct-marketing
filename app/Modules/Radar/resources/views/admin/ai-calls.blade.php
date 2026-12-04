@extends('radar::admin.layout', ['title' => 'Nhật ký AI'])
@section('radar')
<p class="text-[13px] text-ink-2 mb-3">Mọi lời gọi AI của radar (theo lô) và của web (viết lại, thử nghiệm): prompt, kết quả, số token, chi phí. Dùng để kiểm tra chất lượng và ước tính chi phí trên mỗi khách.
    @if (empty(config('radar.ai.prices')))<span class="text-warning">Chưa khai báo giá model trong config/radar.php (ai.prices) nên cột chi phí trên web để trống; radar vẫn gửi chi phí nếu đã khai báo giá bên đó.</span>@endif</p>
<form method="GET" class="card p-3 mb-4 flex flex-wrap items-end gap-2">
    <div><label class="label">Tháng</label><input class="input" type="month" name="month" value="{{ $month }}"></div>
    <div><label class="label">Mục đích</label><select class="select" name="purpose"><option value="">Tất cả</option>@foreach ($purposes as $p)<option @selected(($filters['purpose'] ?? '') === $p)>{{ $p }}</option>@endforeach</select></div>
    <div><label class="label">Model</label><select class="select" name="model"><option value="">Tất cả</option>@foreach ($models as $m)<option @selected(($filters['model'] ?? '') === $m)>{{ $m }}</option>@endforeach</select></div>
    <div><label class="label">Nơi gọi</label><select class="select" name="origin"><option value="">Tất cả</option><option value="radar" @selected(($filters['origin'] ?? '') === 'radar')>Radar</option><option value="web" @selected(($filters['origin'] ?? '') === 'web')>Web</option></select></div>
    <div><label class="label">Công ty</label><select class="select" name="company_id"><option value="">Tất cả</option>@foreach ($companyNames as $id => $n)<option value="{{ $id }}" @selected(($filters['company_id'] ?? '') == $id)>{{ $n }}</option>@endforeach</select></div>
    <button class="btn">Lọc</button>
</form>

<div class="grid lg:grid-cols-4 sm:grid-cols-2 gap-3 mb-5">
    <div class="card p-4"><div class="text-xs text-ink-2">Lời gọi</div><div class="text-2xl font-semibold num">{{ number_format((int) $totals->calls, 0, ',', '.') }}</div></div>
    <div class="card p-4"><div class="text-xs text-ink-2">Token vào</div><div class="text-2xl font-semibold num">{{ number_format((int) $totals->input_tokens, 0, ',', '.') }}</div></div>
    <div class="card p-4"><div class="text-xs text-ink-2">Token ra</div><div class="text-2xl font-semibold num">{{ number_format((int) $totals->output_tokens, 0, ',', '.') }}</div></div>
    <div class="card p-4"><div class="text-xs text-ink-2">Chi phí</div><div class="text-2xl font-semibold num">{{ $totals->cost ? '$'.number_format($totals->cost, 2) : '—' }}</div></div>
</div>

<div class="grid lg:grid-cols-3 gap-4 mb-5">
    @foreach (['Theo mục đích' => [$byPurpose, 'purpose'], 'Theo model' => [$byModel, 'model'], 'Theo công ty' => [$byCompany, 'company_id']] as $title => [$rows, $key])
        <section class="card overflow-x-auto">
            <header class="px-4 py-2.5 border-b border-line"><h3 class="font-semibold text-[13px]">{{ $title }}</h3></header>
            <table class="table">
                <tbody>
                @forelse ($rows as $r)
                    <tr><td class="text-[13px]">{{ $key === 'company_id' ? ($companyNames[$r->company_id] ?? 'Không gắn công ty') : $r->{$key} }}</td><td class="text-right num text-[13px]">{{ $r->calls }} lượt</td><td class="text-right num text-[13px]">{{ $r->cost ? '$'.number_format($r->cost, 3) : number_format((int) $r->input_tokens + (int) $r->output_tokens, 0, ',', '.').' tk' }}</td></tr>
                @empty <tr><td class="text-ink-3 text-[13px]">—</td></tr> @endforelse
                </tbody>
            </table>
        </section>
    @endforeach
</div>

<section class="card overflow-x-auto">@include('radar::admin.partials-ai-table', ['calls' => $calls])</section>
<div class="mt-4">{{ $calls->links() }}</div>
@endsection
