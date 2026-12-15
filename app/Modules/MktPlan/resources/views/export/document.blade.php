@php($C = \App\Modules\MktPlan\Support\BriefOptions::CHANNELS)
@php($Cm = \App\Modules\MktPlan\Models\Campaign::class)
@php($P = \App\Modules\MktPlan\Models\Post::class)
@php($s = $plan->brief_snapshot ?? [])
@component('mktplan::export._layout', ['company' => $company, 'plan' => $plan, 'orientation' => 'portrait'])
    <header class="flex items-center gap-4 pb-5 mb-6 border-b border-line">
        <x-company-logo :company="$company" :size="48" />
        <div>
            <p class="text-xs uppercase tracking-wider text-ink-3">Kế hoạch marketing · {{ $company->name }}</p>
            <h1 class="text-2xl font-semibold tracking-tight">{{ $plan->title }}</h1>
            <p class="text-[13px] text-ink-2">{{ $plan->periodLabel() }} · {{ \App\Modules\MktPlan\Models\Plan::MODES[$plan->mode] }} · {{ implode(', ', array_map(fn ($c) => $C[$c]['label'] ?? $c, $s['channels'] ?? [])) }}{{ $plan->version > 1 ? ' · bản '.$plan->version : '' }} · {{ $plan->statusLabel() }}</p>
        </div>
    </header>

    @if (! empty($s['personas']))
        <section class="mb-6 print-block">
            <h2 class="text-lg font-semibold mb-2">Khách hàng mục tiêu</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($s['personas'] as $p)
                    <div class="card p-3 text-[13px]"><p class="font-medium">{{ $p['name'] }}{{ ! empty($p['primary']) ? ' (chính)' : '' }}</p>
                        @php($fields = \App\Modules\MktPlan\Support\PersonaFields::flat($s['business_type'] ?? 'b2c'))
                        @foreach ($p['data'] ?? [] as $k => $v)<p class="text-ink-2"><span class="text-ink-3">{{ $fields[$k]['label'] ?? $k }}:</span> {{ is_array($v) ? implode(', ', $v) : $v }}</p>@endforeach
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @foreach (\App\Modules\MktPlan\Models\Plan::SECTIONS as $key => $sec)
        <section class="mb-6 print-block">
            <h2 class="text-lg font-semibold mb-2">{{ $loop->iteration }}. {{ $sec['label'] }}</h2>
            <div class="text-[14px] leading-relaxed whitespace-pre-line">{{ $plan->sections[$key] ?? '—' }}</div>
            @if ($key === 'strategy' && $plan->channel_roles)
                <div class="mt-3 grid gap-2 sm:grid-cols-3">@foreach ($plan->channel_roles as $c => $r)<div class="card p-3 text-[13px]"><b>{{ $C[$c]['label'] ?? $c }}</b><p class="text-ink-2 mt-1">{{ $r }}</p></div>@endforeach</div>
            @endif
            @if ($key === 'objectives' && $plan->kpis)
                @php($periods = collect($plan->periods())->keyBy('key'))
                <table class="table mt-3"><thead><tr><th>Giai đoạn</th><th>Kênh</th><th>Chỉ số</th><th class="text-right">Hiện tại</th><th class="text-right">Mục tiêu</th></tr></thead><tbody>
                    @foreach ($plan->kpis as $k)<tr><td>{{ $periods[$k['period']]['label'] ?? $k['period'] }}</td><td>{{ $C[$k['channel']]['label'] ?? $k['channel'] }}</td><td>{{ $k['metric'] }}</td><td class="text-right">{{ $k['baseline'] !== null ? number_format($k['baseline'], 0, ',', '.') : '—' }}</td><td class="text-right font-medium">{{ $k['target'] !== null ? number_format($k['target'], 0, ',', '.') : '—' }}</td></tr>@endforeach
                </tbody></table>
            @endif
        </section>
    @endforeach

    <section class="mb-6 page-break">
        <h2 class="text-lg font-semibold mb-3">Chiến dịch</h2>
        @foreach ($plan->campaigns as $c)
            <div class="card p-4 mb-3 print-block text-[13px]">
                <p class="font-semibold text-[14px]">{{ $c->name }} <span class="text-ink-3 font-normal">· {{ $Cm::TYPES[$c->type]['label'] }} · {{ $Cm::FUNNELS[$c->funnel]['short'] }} · {{ $c->start_date->format('d/m') }}–{{ $c->end_date->format('d/m/Y') }} · {{ implode(', ', array_map(fn ($x) => $C[$x]['label'] ?? $x, $c->channels ?? [])) }}</span></p>
                @if ($c->objective)<p class="mt-1"><span class="text-ink-3">Mục tiêu:</span> {{ $c->objective }}</p>@endif
                @if ($c->key_message)<p><span class="text-ink-3">Thông điệp:</span> {{ $c->key_message }}</p>@endif
                @if ($c->description)<p class="mt-1 whitespace-pre-line text-ink-2">{{ $c->description }}</p>@endif
                @if ($c->kpis)<p class="mt-1 text-ink-2">KPI: {{ collect($c->kpis)->map(fn ($k) => $k['metric'].($k['target'] !== null ? ': '.number_format($k['target'], 0, ',', '.') : ''))->implode(' · ') }}</p>@endif
            </div>
        @endforeach
    </section>

    <section class="mb-6 page-break">
        <h2 class="text-lg font-semibold mb-3">Ngân sách</h2>
        @include('mktplan::plans._budget_tables')
    </section>

    @if ($plan->posts->isNotEmpty())
        <section class="page-break">
            <h2 class="text-lg font-semibold mb-3">Lịch nội dung</h2>
            @foreach ($plan->posts->groupBy(fn ($p) => $p->month->format('m/Y')) as $m => $list)
                <h3 class="font-semibold mt-4 mb-2">Tháng {{ $m }}</h3>
                <table class="table text-[12px]"><thead><tr><th>Ngày</th><th>Kênh</th><th>Chủ đề</th><th>Loại</th><th>Chiến dịch</th></tr></thead><tbody>
                    @foreach ($list as $p)<tr><td class="whitespace-nowrap">{{ $p->publish_at->format('d/m H:i') }}</td><td>{{ $P::CHANNELS[$p->channel]['label'] }}</td><td>{{ $p->title }}</td><td class="whitespace-nowrap">{{ $P::MIX[$p->mix] }} · {{ $P::FORMATS[$p->format]['label'] }}</td><td>{{ $p->campaign?->name }}</td></tr>@endforeach
                </tbody></table>
            @endforeach
        </section>
    @endif
@endcomponent
