{{-- Form thêm/sửa chiến dịch. Tham số: $plan, $campaign (mới hoặc đã có) --}}
@php($Cm = \App\Modules\MktPlan\Models\Campaign::class)
@php($chs = $plan->brief_snapshot['channels'] ?? [])
@php($personas = array_column($plan->brief_snapshot['personas'] ?? [], 'name'))
@php($fid = 'c'.($campaign->id ?? 'new'))
<form method="POST" action="{{ $campaign->exists ? route('mktplan.campaigns.update', [$plan, $campaign]) : route('mktplan.campaigns.store', $plan) }}" class="space-y-4" data-leave-guard
      x-data="{ kpis: @js(array_values($campaign->kpis ?? [])) }">
    @csrf @if ($campaign->exists) @method('PUT') @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2"><label class="label" for="{{ $fid }}-name">Tên chiến dịch</label><input class="input" id="{{ $fid }}-name" name="name" required maxlength="255" value="{{ $campaign->name }}"></div>
        <div><label class="label" for="{{ $fid }}-type">Loại</label><select class="select" id="{{ $fid }}-type" name="type">@foreach ($Cm::TYPES as $k => $t)<option value="{{ $k }}" @selected($campaign->type === $k)>{{ $t['label'] }} · {{ $t['hint'] }}</option>@endforeach</select></div>
        <div><label class="label" for="{{ $fid }}-funnel">Tầng phễu</label><select class="select" id="{{ $fid }}-funnel" name="funnel">@foreach ($Cm::FUNNELS as $k => $f)<option value="{{ $k }}" @selected($campaign->funnel === $k)>{{ $f['short'] }} · {{ $f['label'] }}</option>@endforeach</select></div>
        <div><label class="label" for="{{ $fid }}-from">Bắt đầu</label><input class="input" type="date" id="{{ $fid }}-from" name="start_date" required value="{{ $campaign->start_date?->format('Y-m-d') ?? $plan->start_month->format('Y-m-d') }}" min="{{ $plan->start_month->format('Y-m-d') }}" max="{{ $plan->endMonth()->endOfMonth()->format('Y-m-d') }}"></div>
        <div><label class="label" for="{{ $fid }}-to">Kết thúc</label><input class="input" type="date" id="{{ $fid }}-to" name="end_date" required value="{{ $campaign->end_date?->format('Y-m-d') ?? $plan->start_month->endOfMonth()->format('Y-m-d') }}" min="{{ $plan->start_month->format('Y-m-d') }}" max="{{ $plan->endMonth()->endOfMonth()->format('Y-m-d') }}"></div>
        <div class="sm:col-span-2"><span class="label">Kênh</span>@include('mktplan::partials.chips', ['name' => 'channels', 'options' => collect($chs)->mapWithKeys(fn ($c) => [$c => \App\Modules\MktPlan\Support\BriefOptions::CHANNELS[$c]['label'] ?? $c])->all(), 'selected' => $campaign->channels ?? $chs])</div>
        <div><label class="label" for="{{ $fid }}-persona">Persona</label><input class="input" id="{{ $fid }}-persona" name="persona_name" list="{{ $fid }}-personas" value="{{ $campaign->persona_name }}"><datalist id="{{ $fid }}-personas">@foreach ($personas as $p)<option value="{{ $p }}">@endforeach</datalist></div>
        <div><label class="label" for="{{ $fid }}-obj">Mục tiêu quảng cáo</label><select class="select" id="{{ $fid }}-obj" name="ad_objective"><option value="">Không chạy quảng cáo</option>@foreach (\App\Modules\MktPlan\Support\Pricing::OBJECTIVES as $k => $l)<option value="{{ $k }}" @selected($campaign->ad_objective === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label" for="{{ $fid }}-budget">Ngân sách quảng cáo cả chiến dịch (VND)</label><input class="input num" type="number" min="0" step="100000" id="{{ $fid }}-budget" name="ad_budget" value="{{ $campaign->ad_budget }}"><p class="help">Dùng ở chế độ ngân sách Ước tính.</p></div>
        <div><label class="label" for="{{ $fid }}-leads">Lead mục tiêu</label><input class="input num" type="number" min="0" id="{{ $fid }}-leads" name="lead_target" value="{{ $campaign->lead_target }}"><p class="help">Có lead mục tiêu + mục tiêu "Lead" thì tính ngân sách = lead × CPL.</p></div>
        <div class="sm:col-span-2"><label class="label" for="{{ $fid }}-objective">Mục tiêu chiến dịch</label><textarea class="input min-h-[50px] py-2" id="{{ $fid }}-objective" name="objective">{{ $campaign->objective }}</textarea></div>
        <div class="sm:col-span-2"><label class="label" for="{{ $fid }}-msg">Thông điệp chính</label><textarea class="input min-h-[50px] py-2" id="{{ $fid }}-msg" name="key_message">{{ $campaign->key_message }}</textarea></div>
        <div class="sm:col-span-2"><label class="label" for="{{ $fid }}-desc">Ý tưởng triển khai</label><textarea class="input min-h-[90px] py-2" id="{{ $fid }}-desc" name="description">{{ $campaign->description }}</textarea></div>
    </div>
    @if ($plan->mode === 'kpi')
        <div>
            <span class="label">KPI chiến dịch</span>
            <template x-for="(k, i) in kpis" :key="i">
                <div class="flex gap-2 mb-2">
                    <input class="input" :name="`kpis[${i}][metric]`" x-model="k.metric" placeholder="Chỉ số" aria-label="Chỉ số">
                    <input class="input num w-32" type="number" min="0" step="any" :name="`kpis[${i}][target]`" x-model="k.target" placeholder="Mục tiêu" aria-label="Mục tiêu">
                    <button type="button" class="btn btn-ghost btn-icon" @click="kpis.splice(i, 1); $dispatch('input')" aria-label="Xoá"><i class="ti ti-x"></i></button>
                </div>
            </template>
            <button type="button" class="btn btn-sm" @click="kpis.push({ metric: '', target: null }); $dispatch('input')"><i class="ti ti-plus"></i>Thêm KPI</button>
        </div>
    @endif
    <div class="flex items-center gap-2">
        <button class="btn btn-primary btn-sm"><i class="ti ti-device-floppy"></i>{{ $campaign->exists ? 'Lưu chiến dịch' : 'Thêm chiến dịch' }}</button>
    </div>
</form>
