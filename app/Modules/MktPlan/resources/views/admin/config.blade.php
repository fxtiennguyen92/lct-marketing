@extends('layouts.app', ['title' => 'Cài đặt · Plan Marketing'])
@section('content')
@php($B = \App\Modules\MktPlan\Models\AdBenchmark::class)
@php($P = \App\Modules\MktPlan\Support\Pricing::class)
<div>
    <h1 class="text-xl font-semibold tracking-tight">Plan Marketing · Cài đặt</h1>
    <p class="text-[13px] text-ink-2 mt-0.5 mb-5">Áp dụng cho mọi công ty. Mọi con số chi phí trong kế hoạch được tính từ bảng đơn giá và benchmark ở đây, AI không tự đưa ra số.</p>

    @include('partials.flash')

    {{-- AI --}}
    <form method="POST" action="{{ route('mktplan.admin.ai.update') }}" class="card p-5 space-y-5 max-w-5xl" id="ai" data-leave-guard>
        @csrf @method('PUT')
        <div>
            <h2 class="font-semibold text-[15px]">Model Gemini</h2>
            <p class="text-[13px] text-ink-2">Dùng chung API key với Check SEO.
                @if ($geminiReady)<span class="text-success"><i class="ti ti-circle-check"></i> Đã có key.</span>
                @else<span class="text-warning"><i class="ti ti-alert-triangle"></i> Chưa có key.</span> Nhập ở @if (\Illuminate\Support\Facades\Route::has('seocheck.admin.config'))<a class="text-accent hover:underline" href="{{ route('seocheck.admin.config') }}">Check SEO → Cấu hình AI</a>@else Check SEO → Cấu hình AI (hoặc GEMINI_API_KEY trong .env)@endif.@endif
            </p>
        </div>
        <div class="grid gap-4 md:grid-cols-2">
            @foreach (\App\Modules\MktPlan\Support\AiSettings::TASKS as $task => $t)
                <div>
                    <label class="label" for="model-{{ $task }}">{{ $t['label'] }}</label>
                    <input class="input" id="model-{{ $task }}" name="models[{{ $task }}]" list="model-choices" value="{{ old("models.{$task}", $models[$task]) }}" required>
                    <p class="help">{{ $t['hint'] }}</p>
                </div>
            @endforeach
            <datalist id="model-choices">@foreach (config('mktplan.gemini.choices') as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach</datalist>
        </div>
        <div class="max-w-xs">
            <label class="label" for="budget">Trần chi phí mỗi ngày (USD)</label>
            <input id="budget" name="budget" type="number" step="0.5" min="0" max="500" class="input" value="{{ old('budget', $budget) }}" required>
            <p class="help">Riêng cho Plan Marketing. Vượt trần thì phần AI tạm dừng đến hôm sau.</p>
        </div>
        <p class="text-xs text-ink-3">Giá model trong cấu hình kiểm tra ngày 15/12/2026. Google đổi model và giá thường xuyên, hãy xem lại ở ai.google.dev/gemini-api/docs/pricing khi đổi model.</p>
        <button class="btn btn-primary">Lưu cấu hình AI</button>
    </form>

    {{-- Đơn giá sản xuất --}}
    <form method="POST" action="{{ route('mktplan.admin.rates.update') }}" class="card mt-6" id="rates" data-leave-guard>
        @csrf @method('PUT')
        <div class="px-5 pt-4 pb-2">
            <h2 class="font-semibold text-[15px]">Đơn giá sản xuất nội dung (VND)</h2>
            <p class="text-[13px] text-ink-2">Dùng để tính chi phí sản xuất theo lịch đăng. Nhập một giá thì dùng cho cả thấp và cao. Để trống = chưa có giá, kế hoạch sẽ báo thiếu.</p>
        </div>
        <div class="overflow-x-auto"><table class="table w-full">
            <thead><tr><th class="w-[280px]">Hạng mục</th><th class="w-[110px]">Đơn vị</th><th class="w-[170px]">Giá thấp</th><th class="w-[170px]">Giá cao</th><th>Ghi chú</th></tr></thead>
            <tbody>
                @foreach ($rates as $r)
                    <tr>
                        <td class="font-medium whitespace-nowrap">{{ $r->name }} @unless ($r->isPriced())<span class="badge badge-warning ml-1">Chưa có giá</span>@endunless</td>
                        <td class="text-ink-2 whitespace-nowrap">{{ $r->unit }}</td>
                        <td><input class="input num" type="number" min="0" step="1000" name="rates[{{ $r->id }}][price_low]" value="{{ old("rates.{$r->id}.price_low", $r->price_low) }}" aria-label="Giá thấp {{ $r->name }}"></td>
                        <td><input class="input num" type="number" min="0" step="1000" name="rates[{{ $r->id }}][price_high]" value="{{ old("rates.{$r->id}.price_high", $r->price_high) }}" aria-label="Giá cao {{ $r->name }}"></td>
                        <td><input class="input" name="rates[{{ $r->id }}][note]" value="{{ old("rates.{$r->id}.note", $r->note) }}" aria-label="Ghi chú {{ $r->name }}"></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        <div class="px-5 py-4"><button class="btn btn-primary">Lưu bảng đơn giá</button></div>
    </form>

    {{-- Benchmark quảng cáo --}}
    <form method="POST" action="{{ route('mktplan.admin.benchmarks.update') }}" class="card mt-6" id="benchmarks" data-leave-guard>
        @csrf @method('PUT')
        <div class="px-5 pt-4 pb-2">
            <h2 class="font-semibold text-[15px]">Benchmark quảng cáo (VND)</h2>
            <p class="text-[13px] text-ink-2">Mức chi phí tham khảo cho thị trường Việt Nam, áp dụng chung mọi ngành. Nên lấy từ số thực tế của các khách đang chạy, ghi rõ nguồn và ngày kiểm tra. Kế hoạch dùng mức trung bình, kèm khoảng thấp – cao.</p>
        </div>
        <div class="overflow-x-auto"><table class="table table-pinned">
            <thead>
                <tr><th rowspan="2">Kênh · Mục tiêu</th>
                    @foreach ($B::METRICS as $label)<th colspan="3" class="text-center">{{ $label }}</th>@endforeach
                    <th rowspan="2">CTR %</th><th rowspan="2">Nguồn</th><th rowspan="2">Ngày kiểm tra</th></tr>
                <tr class="sub-head">@foreach ($B::METRICS as $m)@foreach ($B::LEVELS as $l)<th class="text-xs font-normal text-ink-3">{{ $l }}</th>@endforeach @endforeach</tr>
            </thead>
            <tbody>
                @foreach ($benchmarks as $b)
                    <tr>
                        <td class="whitespace-nowrap"><span class="font-medium">{{ $P::CHANNELS[$b->channel] ?? $b->channel }}</span> · {{ $P::OBJECTIVES[$b->objective] ?? $b->objective }}{{ $b->industry ? ' · '.$b->industry : '' }}</td>
                        @foreach (array_keys($B::METRICS) as $m)
                            @foreach (array_keys($B::LEVELS) as $l)
                                <td><input class="input num px-1.5" style="width: 88px" type="number" min="0" name="benchmarks[{{ $b->id }}][{{ $m }}_{{ $l }}]" value="{{ old("benchmarks.{$b->id}.{$m}_{$l}", $b->{"{$m}_{$l}"}) }}" aria-label="{{ $m }} {{ $l }}"></td>
                            @endforeach
                        @endforeach
                        <td><input class="input num w-20 px-1.5" type="number" min="0" max="100" step="0.01" name="benchmarks[{{ $b->id }}][ctr]" value="{{ old("benchmarks.{$b->id}.ctr", $b->ctr) }}" aria-label="CTR"></td>
                        <td><input class="input w-44" name="benchmarks[{{ $b->id }}][source]" value="{{ old("benchmarks.{$b->id}.source", $b->source) }}" aria-label="Nguồn"></td>
                        <td><input class="input w-36" type="date" name="benchmarks[{{ $b->id }}][checked_at]" value="{{ old("benchmarks.{$b->id}.checked_at", $b->checked_at?->format('Y-m-d')) }}" aria-label="Ngày kiểm tra"></td>
                    </tr>
                @endforeach
            </tbody>
        </table></div>
        <div class="px-5 py-4"><button class="btn btn-primary">Lưu benchmark</button></div>
    </form>
</div>
@endsection
