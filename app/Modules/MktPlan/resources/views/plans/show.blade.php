@extends('layouts.company', ['title' => $plan->title.' · Plan Marketing'])
@section('page')
@php($staff = auth()->user()->isStaff())
@php($editable = $staff && $plan->isEditable())
@php($channels = $plan->brief_snapshot['channels'] ?? [])
@php($C = \App\Modules\MktPlan\Support\BriefOptions::CHANNELS)
@include('mktplan::partials.header', ['heading' => 'Kế hoạch', 'plan' => $plan])

{{-- Tạo bằng AI: chạy lần lượt các bước còn thiếu --}}
@if ($staff && $nextStep)
    <section class="card p-5 mb-5" x-data="mktGenerate(@js(collect(\App\Modules\MktPlan\Support\PlanGenerator::STEPS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'done' => ! empty($plan->generation[$key]), 'url' => route('mktplan.plans.step', [$plan, $key])])->values()), {{ request()->boolean('generate') && $aiReady ? 'true' : 'false' }})">
        <h2 class="font-semibold text-[15px] flex items-center gap-2"><i class="ti ti-sparkles text-accent"></i>Tạo kế hoạch bằng AI</h2>
        <ol class="mt-3 space-y-2">
            <template x-for="s in steps" :key="s.key">
                <li class="flex items-center gap-2 text-[13px]">
                    <i class="ti" :class="s.done ? 'ti-circle-check text-success' : (running === s.key ? 'ti-loader-2 animate-spin text-accent' : 'ti-circle-dashed text-ink-3')"></i>
                    <span x-text="s.label" :class="s.done ? 'text-ink-2' : ''"></span>
                </li>
            </template>
        </ol>
        <p x-show="error" x-cloak class="mt-3 text-[13px] text-danger" x-text="error"></p>
        <div class="mt-4 flex items-center gap-2">
            <button type="button" class="btn btn-primary btn-sm" @click="run()" :disabled="running" @disabled(! $aiReady)><i class="ti" :class="running ? 'ti-loader-2 animate-spin' : 'ti-player-play'"></i><span x-text="running ? 'Đang tạo…' : (error ? 'Thử lại' : 'Chạy các bước còn lại')"></span></button>
            @unless ($aiReady)<span class="text-xs text-warning">Chưa có API key Gemini.</span>@endunless
        </div>
    </section>
@endif

<div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px] items-start">
<form method="POST" action="{{ route('mktplan.plans.sections', $plan) }}" class="space-y-4 min-w-0" x-data="{ edit: false }" data-leave-guard>
    @csrf @method('PUT')
    @if ($editable)
        <div class="flex items-center gap-2">
            <p class="text-[13px] text-ink-2">Khung SOSTAC. Mọi phần đều sửa được.</p>
            <button type="button" class="btn btn-sm ml-auto" x-show="!edit" @click="edit = true"><i class="ti ti-pencil"></i>Sửa nội dung</button>
            <template x-if="edit"><span class="ml-auto flex gap-2"><button type="button" class="btn btn-sm btn-ghost" @click="if (!$root.dataset.dirty || confirm('Bỏ các thay đổi chưa lưu?')) location.reload()">Huỷ</button><button class="btn btn-sm btn-primary"><i class="ti ti-device-floppy"></i>Lưu</button></span></template>
        </div>
    @endif

    @foreach (\App\Modules\MktPlan\Models\Plan::SECTIONS as $key => $sec)
        <section class="card p-5 print-block" id="sec-{{ $key }}">
            <h2 class="font-semibold text-[15px]"><span class="text-ink-3 mr-1">{{ $loop->iteration }}.</span>{{ $sec['label'] }}</h2>
            <p class="text-xs text-ink-3 mb-3">{{ $sec['hint'] }}</p>
            @php($text = $plan->sections[$key] ?? '')
            <div x-show="!edit" class="text-[14px] leading-relaxed whitespace-pre-line">{{ $text ?: '—' }}</div>
            @if ($editable)
                <textarea x-show="edit" x-cloak class="input min-h-[180px] py-2 leading-relaxed" name="sections[{{ $key }}]">{{ $text }}</textarea>
            @endif

            @if ($key === 'strategy' && $channels)
                <h3 class="mt-4 text-[13px] font-semibold">Vai trò từng kênh</h3>
                <div class="mt-2 grid gap-3 sm:grid-cols-{{ min(3, count($channels)) }}">
                    @foreach ($channels as $c)
                        <div class="rounded-md bg-surface-2 p-3">
                            <div class="text-[13px] font-medium flex items-center gap-1.5"><i class="ti {{ $C[$c]['icon'] ?? 'ti-point' }} text-ink-3"></i>{{ $C[$c]['label'] ?? $c }}</div>
                            <p x-show="!edit" class="mt-1 text-[13px] text-ink-2">{{ $plan->channel_roles[$c] ?? '—' }}</p>
                            @if ($editable)<textarea x-show="edit" x-cloak class="input mt-1 min-h-[70px] py-2" name="channel_roles[{{ $c }}]">{{ $plan->channel_roles[$c] ?? '' }}</textarea>@endif
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        @if ($key === 'objectives' && $plan->mode === 'kpi')
            @include('mktplan::plans._kpis')
        @endif
    @endforeach
</form>
{{-- Form KPI riêng: các ô trong bảng KPI gắn vào form này bằng thuộc tính form="kpi-form" --}}
<form method="POST" action="{{ route('mktplan.plans.kpis', $plan) }}" id="kpi-form" class="hidden" data-leave-guard>@csrf @method('PUT')</form>

<aside class="space-y-4 xl:sticky xl:top-20">
    <section class="card p-4">
        <div class="flex items-center gap-2">
            <h2 class="font-semibold text-[14px]">Chi phí ước tính</h2>
            <a href="{{ route('mktplan.plans.budget', $plan) }}" class="ml-auto text-xs text-accent hover:underline">Chi tiết</a>
        </div>
        @include('mktplan::plans._money', ['range' => $cost['total'], 'class' => 'text-xl font-semibold mt-2'])
        <dl class="mt-3 space-y-1 text-[13px]">
            <div class="flex"><dt class="text-ink-2">Sản xuất nội dung</dt><dd class="ml-auto">@include('mktplan::plans._money', ['range' => $cost['production']])</dd></div>
            <div class="flex"><dt class="text-ink-2">Quảng cáo</dt><dd class="ml-auto">@include('mktplan::plans._money', ['range' => $cost['ads']['total']])</dd></div>
        </dl>
        @if ($cost['warnings'])<p class="mt-2 text-xs text-warning"><i class="ti ti-alert-triangle"></i> {{ count($cost['warnings']) }} lưu ý, xem ở tab Ngân sách.</p>@endif
    </section>

    @if ($staff)
        <details class="card p-4" @if ($errors->hasAny(['title', 'months', 'monthly_budget'])) open @endif>
            <summary class="cursor-pointer font-semibold text-[14px]">Thiết lập kế hoạch</summary>
            <form method="POST" action="{{ route('mktplan.plans.update', $plan) }}" class="mt-3 space-y-3" x-data="{ budget: @js($plan->budget_mode) }" data-leave-guard>
                @csrf @method('PUT')
                <div><label class="label" for="pt">Tên</label><input class="input" id="pt" name="title" value="{{ old('title', $plan->title) }}" required @disabled(! $editable)></div>
                <div><label class="label" for="pm">Số tháng (1–12)</label><input class="input num" type="number" min="1" max="12" id="pm" name="months" value="{{ old('months', $plan->months) }}" required @disabled(! $editable)><p class="help">Tăng để gia hạn kế hoạch. Giảm thì bỏ các bài của tháng nằm ngoài.</p></div>
                <div><label class="label" for="pmode">Mục tiêu</label><select class="select" id="pmode" name="mode" @disabled(! $editable)>@foreach (\App\Modules\MktPlan\Models\Plan::MODES as $k => $l)<option value="{{ $k }}" @selected($plan->mode === $k)>{{ $l }}</option>@endforeach</select></div>
                <div><label class="label" for="pb">Ngân sách</label><select class="select" id="pb" name="budget_mode" x-model="budget" @disabled(! $editable)>@foreach (\App\Modules\MktPlan\Models\Plan::BUDGET_MODES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                <div x-show="budget === 'fixed'"><label class="label" for="pmb">Ngân sách mỗi tháng (VND)</label><input class="input num" type="number" min="0" step="100000" id="pmb" name="monthly_budget" value="{{ old('monthly_budget', $plan->monthly_budget) }}" @disabled(! $editable)></div>
                @if ($editable)<button class="btn btn-sm btn-primary">Lưu thiết lập</button>@endif
            </form>
            @if ($editable)
                <div class="mt-4 pt-3 border-t border-line flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('mktplan.plans.regenerate', $plan) }}" onsubmit="return confirm('Tạo lại toàn bộ nội dung kế hoạch và chiến dịch bằng AI từ brief mới nhất? Nội dung hiện tại sẽ bị thay.')">@csrf
                        <button class="btn btn-sm"><i class="ti ti-refresh"></i>Tạo lại bằng AI</button>
                    </form>
                    <form method="POST" action="{{ route('mktplan.plans.destroy', $plan) }}" onsubmit="return confirm('Xoá kế hoạch này cùng chiến dịch, lịch và góp ý?')">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-ghost btn-danger"><i class="ti ti-trash"></i>Xoá</button>
                    </form>
                </div>
            @endif
        </details>
    @endif

    <section class="card p-4">
        <h2 class="font-semibold text-[14px] mb-2">Góp ý chung cho kế hoạch</h2>
        @include('mktplan::partials.comments', ['comments' => $plan->comments()->where('target_type', 'plan')->with('user')->get(), 'type' => 'plan', 'id' => null])
    </section>
</aside>
</div>
@endsection
