@extends('layouts.company', ['title' => 'Tạo kế hoạch · Plan Marketing'])
@section('page')
@php($cfg = config('mktplan.plan_months'))
@include('mktplan::partials.header', ['heading' => 'Tạo kế hoạch', 'sub' => 'AI soạn kế hoạch theo khung SOSTAC và đề xuất chiến dịch Hero – Hub – Help từ brief hiện tại. Mọi phần đều sửa được sau đó.'])

@if ($errors->has('brief') || ! $brief?->channels || ! $brief?->personas?->count())
    <div class="mb-4 rounded-md px-3 py-2.5 text-[13px] bg-warning-soft flex items-start gap-2">
        <i class="ti ti-alert-triangle text-warning mt-0.5"></i>
        <span>Brief cần có ít nhất 1 kênh và 1 persona. <a class="text-accent hover:underline" href="{{ route('mktplan.brief.edit') }}">Mở brief</a></span>
    </div>
@endif

<form method="POST" action="{{ route('mktplan.plans.store') }}" class="card p-5 space-y-5 max-w-3xl" x-data="{ months: {{ (int) old('months', $cfg['default']) }}, custom: {{ in_array((int) old('months', $cfg['default']), $cfg['presets'], true) ? 'false' : 'true' }}, budget: @js(old('budget_mode', 'estimate')) }" data-leave-guard>
    @csrf
    <div>
        <label class="label" for="title">Tên kế hoạch</label>
        <input class="input" id="title" name="title" required maxlength="255" value="{{ old('title', 'Kế hoạch marketing '.$company->name.' '.$defaultStart->format('m/Y')) }}">
    </div>

    <div class="grid gap-5 sm:grid-cols-2">
        <div>
            <label class="label" for="start_month">Tháng bắt đầu</label>
            <input class="input" type="month" id="start_month" name="start_month" required value="{{ old('start_month', $defaultStart->format('Y-m')) }}">
        </div>
        <div>
            <span class="label">Độ dài</span>
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach ($cfg['presets'] as $m)
                    <button type="button" class="h-8 px-3 rounded-full border text-[13px]" :class="!custom && months === {{ $m }} ? 'border-accent bg-accent-soft text-accent' : 'border-line text-ink-2 hover:border-line-strong'" @click="custom = false; months = {{ $m }}; $dispatch('input')">{{ $m }} tháng</button>
                @endforeach
                <button type="button" class="h-8 px-3 rounded-full border text-[13px]" :class="custom ? 'border-accent bg-accent-soft text-accent' : 'border-line text-ink-2 hover:border-line-strong'" @click="custom = true; $nextTick(() => $refs.months.focus())">Tuỳ chọn</button>
                <input x-show="custom" x-cloak x-ref="months" class="input w-20 num" type="number" min="{{ $cfg['min'] }}" max="{{ $cfg['max'] }}" x-model.number="months" aria-label="Số tháng">
                <input type="hidden" name="months" :value="months">
            </div>
            <p class="help" x-text="months >= 6 ? 'Chia theo quý (mỗi giai đoạn 3 tháng).' : 'Chia theo từng tháng.'"></p>
        </div>
    </div>

    <div>
        <span class="label">Mục tiêu</span>
        <div class="grid sm:grid-cols-2 gap-3">
            @foreach (['direction' => 'Mục tiêu mô tả định tính, không cam kết con số. Hợp với khách mới, chưa có số liệu.', 'kpi' => 'KPI có con số theo giai đoạn và từng kênh, so với số liệu hiện tại (nếu đã kết nối).'] as $key => $hint)
                <label class="cursor-pointer">
                    <input type="radio" name="mode" value="{{ $key }}" class="peer sr-only" @checked(old('mode', 'direction') === $key)>
                    <span class="block rounded-md border border-line p-3 h-full peer-checked:border-accent peer-checked:bg-accent-soft peer-focus-visible:ring-2 peer-focus-visible:ring-accent">
                        <span class="font-medium">{{ \App\Modules\MktPlan\Models\Plan::MODES[$key] }}</span><span class="block text-xs text-ink-2 mt-0.5">{{ $hint }}</span>
                    </span>
                </label>
            @endforeach
        </div>
    </div>

    <div>
        <span class="label">Ngân sách</span>
        <div class="grid sm:grid-cols-2 gap-3">
            @foreach (['estimate' => 'Tạo kế hoạch xong mới tính chi phí sản xuất và quảng cáo (khoảng thấp – cao).', 'fixed' => 'Nhập tổng ngân sách mỗi tháng; hệ thống trừ chi phí sản xuất, chia phần còn lại cho quảng cáo và ước kết quả.'] as $key => $hint)
                <label class="cursor-pointer">
                    <input type="radio" name="budget_mode" value="{{ $key }}" x-model="budget" class="peer sr-only">
                    <span class="block rounded-md border border-line p-3 h-full peer-checked:border-accent peer-checked:bg-accent-soft peer-focus-visible:ring-2 peer-focus-visible:ring-accent">
                        <span class="font-medium">{{ \App\Modules\MktPlan\Models\Plan::BUDGET_MODES[$key] }}</span><span class="block text-xs text-ink-2 mt-0.5">{{ $hint }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        <div x-show="budget === 'fixed'" x-cloak class="mt-3 max-w-xs">
            <label class="label" for="monthly_budget">Ngân sách mỗi tháng (VND)</label>
            <input class="input num" type="number" min="0" step="100000" id="monthly_budget" name="monthly_budget" value="{{ old('monthly_budget') }}">
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-3 pt-1">
        <button class="btn btn-primary" @disabled(! $aiReady)><i class="ti ti-sparkles"></i>Tạo kế hoạch bằng AI</button>
        @unless ($aiReady)<span class="text-xs text-warning"><i class="ti ti-alert-triangle"></i> Chưa có API key Gemini (Check SEO → Cấu hình AI).</span>@endunless
        <span class="text-xs text-ink-3">Mất khoảng 1–2 phút, chạy 3 bước: tình hình và mục tiêu, chiến lược, chiến dịch.</span>
    </div>
</form>
@endsection
