@php($C = \App\Modules\MktPlan\Support\BriefOptions::CHANNELS)
@php($Cm = \App\Modules\MktPlan\Models\Campaign::class)
@php($s = $plan->brief_snapshot ?? [])
@php($money = fn ($r) => view('mktplan::plans._money', ['range' => $r])->render())
@component('mktplan::export._layout', ['company' => $company, 'plan' => $plan, 'orientation' => 'landscape'])
    {{-- Trang bìa --}}
    <section class="slide card p-10 mb-6 flex flex-col justify-center">
        <x-company-logo :company="$company" :size="64" />
        <p class="mt-6 text-sm uppercase tracking-wider text-ink-3">Kế hoạch marketing</p>
        <h1 class="mt-1 text-4xl font-semibold tracking-tight">{{ $plan->title }}</h1>
        <p class="mt-3 text-lg text-ink-2">{{ $company->name }} · {{ $plan->periodLabel() }}</p>
        <p class="mt-1 text-ink-3">{{ implode(' · ', array_map(fn ($c) => $C[$c]['label'] ?? $c, $s['channels'] ?? [])) }}</p>
    </section>

    @foreach (\App\Modules\MktPlan\Models\Plan::SECTIONS as $key => $sec)
        <section class="slide card p-8 mb-6 page-break">
            <p class="text-xs uppercase tracking-wider text-accent">{{ $loop->iteration }} / {{ count(\App\Modules\MktPlan\Models\Plan::SECTIONS) }}</p>
            <h2 class="text-2xl font-semibold mt-1 mb-4">{{ $sec['label'] }}</h2>
            <div class="text-[15px] leading-relaxed whitespace-pre-line columns-1 {{ mb_strlen($plan->sections[$key] ?? '') > 900 ? 'lg:columns-2 print:columns-2 gap-10' : '' }}">{{ $plan->sections[$key] ?? '—' }}</div>
        </section>
    @endforeach

    @foreach ($plan->periods() as $period)
        @php($list = $plan->campaigns->filter(fn ($c) => $c->start_date >= $period['from'] && $c->start_date <= $period['to']))
        @continue($list->isEmpty())
        <section class="slide card p-8 mb-6 page-break">
            <p class="text-xs uppercase tracking-wider text-accent">Chiến dịch</p>
            <h2 class="text-2xl font-semibold mt-1 mb-4">{{ $period['label'] }}</h2>
            <div class="grid gap-4 grid-cols-2">
                @foreach ($list as $c)
                    <div class="rounded-md border border-line p-4">
                        <p class="text-xs text-ink-3">{{ $Cm::TYPES[$c->type]['label'] }} · {{ $Cm::FUNNELS[$c->funnel]['label'] }} · {{ $c->start_date->format('d/m') }}–{{ $c->end_date->format('d/m') }}</p>
                        <p class="font-semibold text-[16px] mt-1">{{ $c->name }}</p>
                        @if ($c->key_message)<p class="mt-2 text-[14px]">{{ $c->key_message }}</p>@endif
                        @if ($c->objective)<p class="mt-1 text-[13px] text-ink-2">{{ $c->objective }}</p>@endif
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach

    <section class="slide card p-8 page-break">
        <p class="text-xs uppercase tracking-wider text-accent">Ngân sách</p>
        <h2 class="text-2xl font-semibold mt-1 mb-6">Chi phí ước tính</h2>
        <div class="grid grid-cols-3 gap-6">
            <div><p class="text-ink-3">Sản xuất nội dung</p><p class="text-2xl font-semibold mt-1">{!! $money($cost['production']) !!}</p></div>
            <div><p class="text-ink-3">Quảng cáo</p><p class="text-2xl font-semibold mt-1">{!! $money($cost['ads']['total']) !!}</p></div>
            <div><p class="text-ink-3">Tổng</p><p class="text-2xl font-semibold mt-1 text-accent">{!! $money($cost['total']) !!}</p></div>
        </div>
        <p class="mt-8 text-sm text-ink-3">Ước tính theo bảng đơn giá và benchmark quảng cáo. Chi tiết ở bản tài liệu.</p>
    </section>
@endcomponent
