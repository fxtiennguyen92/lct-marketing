@extends('layouts.company', ['title' => 'Chiến dịch · '.$plan->title])
@section('page')
@php($staff = auth()->user()->isStaff())
@php($editable = $staff && $plan->isEditable())
@php($reviewing = ! $staff && in_array($plan->status, ['sent', 'changes'], true))
@php($Cm = \App\Modules\MktPlan\Models\Campaign::class)
@php($CH = \App\Modules\MktPlan\Support\BriefOptions::CHANNELS)
@include('mktplan::partials.header', ['heading' => 'Chiến dịch', 'plan' => $plan])

<div class="flex flex-wrap items-center gap-3 mb-4">
    <p class="text-[13px] text-ink-2">Mô hình Hero – Hub – Help. Mỗi chiến dịch gắn một tầng phễu và một persona.</p>
    @if ($editable)
        <details class="ml-auto w-full sm:w-auto" @if ($errors->any() && ! old('_method')) open @endif>
            <summary class="btn btn-sm btn-primary list-none cursor-pointer"><i class="ti ti-plus"></i>Thêm chiến dịch</summary>
            <div class="card p-5 mt-2 sm:absolute sm:right-6 sm:z-20 sm:w-[640px] shadow-xl">@include('mktplan::plans._campaign_form', ['campaign' => new \App\Modules\MktPlan\Models\Campaign])</div>
        </details>
    @endif
</div>

@if ($campaigns->isEmpty())
    <div class="card p-10 text-center text-ink-2">Chưa có chiến dịch. {{ $staff ? 'Chạy bước tạo bằng AI ở trang Kế hoạch hoặc thêm tay.' : '' }}</div>
@endif

@foreach ($plan->periods() as $period)
    @php($list = $campaigns->filter(fn ($c) => $c->start_date >= $period['from'] && $c->start_date <= $period['to']))
    @continue($list->isEmpty())
    <h2 class="mt-6 mb-3 text-[13px] font-semibold uppercase tracking-wider text-ink-3">{{ $period['label'] }}</h2>
    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($list as $c)
            @php($rv = $Cm::REVIEW[$c->review_status])
            @php($thread = $comments[$c->id] ?? collect())
            <article class="card p-5" id="campaign-{{ $c->id }}" x-data="{ edit: false, review: false }">
                <div class="flex items-start gap-2">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5 mb-1">
                            <span class="badge badge-accent">{{ $Cm::TYPES[$c->type]['label'] }}</span>
                            <span class="badge">{{ $Cm::FUNNELS[$c->funnel]['short'] }} · {{ $Cm::FUNNELS[$c->funnel]['label'] }}</span>
                            @if ($plan->status !== 'draft')<span class="badge {{ $rv['badge'] }}">{{ $rv['label'] }}</span>@endif
                        </div>
                        <h3 class="font-semibold text-[15px] leading-snug">{{ $c->name }}</h3>
                        <p class="text-xs text-ink-3 mt-0.5">{{ $c->start_date->format('d/m') }} – {{ $c->end_date->format('d/m/Y') }}
                            @foreach ($c->channels ?? [] as $ch)<i class="ti {{ $CH[$ch]['icon'] ?? '' }} ml-1" title="{{ $CH[$ch]['label'] ?? $ch }}"></i>@endforeach
                            · {{ $c->posts_count }} bài trong lịch
                        </p>
                    </div>
                    @if ($editable)
                        <div class="ml-auto flex shrink-0">
                            <button type="button" class="btn btn-ghost btn-icon" @click="edit = !edit" aria-label="Sửa"><i class="ti ti-pencil"></i></button>
                            <form method="POST" action="{{ route('mktplan.campaigns.destroy', [$plan, $c]) }}" onsubmit="return confirm('Xoá chiến dịch này? Các bài trong lịch vẫn giữ, chỉ bỏ liên kết.')">@csrf @method('DELETE')
                                <button class="btn btn-ghost btn-icon" aria-label="Xoá"><i class="ti ti-trash"></i></button>
                            </form>
                        </div>
                    @endif
                </div>

                <div x-show="!edit" class="mt-3 space-y-2 text-[13px]">
                    @if ($c->objective)<p><span class="text-ink-3">Mục tiêu:</span> {{ $c->objective }}</p>@endif
                    @if ($c->key_message)<p><span class="text-ink-3">Thông điệp:</span> {{ $c->key_message }}</p>@endif
                    @if ($c->persona_name)<p><span class="text-ink-3">Persona:</span> {{ $c->persona_name }}</p>@endif
                    @if ($c->description)<p class="whitespace-pre-line text-ink-2">{{ $c->description }}</p>@endif
                    @if ($c->kpis)
                        <div class="flex flex-wrap gap-1.5">@foreach ($c->kpis as $k)<span class="badge">{{ $k['metric'] }}{{ $k['target'] !== null ? ': '.number_format($k['target'], 0, ',', '.') : '' }}</span>@endforeach</div>
                    @endif
                    @if ($c->ad_objective || $c->ad_budget || $c->lead_target)
                        <p class="text-xs text-ink-2"><i class="ti ti-speakerphone text-ink-3"></i> Quảng cáo: {{ \App\Modules\MktPlan\Support\Pricing::OBJECTIVES[$c->ad_objective] ?? 'chưa chọn mục tiêu' }}
                            @if ($c->ad_budget) · {{ number_format($c->ad_budget, 0, ',', '.') }} đ @endif
                            @if ($c->lead_target) · {{ number_format($c->lead_target, 0, ',', '.') }} lead mục tiêu @endif</p>
                    @endif
                </div>
                @if ($editable)
                    <div x-show="edit" x-cloak class="mt-4 pt-4 border-t border-line">@include('mktplan::plans._campaign_form', ['campaign' => $c])</div>
                @endif

                {{-- Duyệt (khách) --}}
                @if ($reviewing)
                    <div class="mt-4 flex flex-wrap items-center gap-2">
                        <form method="POST" action="{{ route('mktplan.plans.decide', $plan) }}">@csrf
                            <input type="hidden" name="target_type" value="campaign"><input type="hidden" name="target_id" value="{{ $c->id }}"><input type="hidden" name="decision" value="approved">
                            <button class="btn btn-sm {{ $c->review_status === 'approved' ? 'btn-primary' : '' }}"><i class="ti ti-check"></i>Duyệt</button>
                        </form>
                        <button type="button" class="btn btn-sm" @click="review = !review"><i class="ti ti-message-exclamation"></i>Yêu cầu sửa</button>
                    </div>
                    <form x-show="review" x-cloak method="POST" action="{{ route('mktplan.plans.decide', $plan) }}" class="mt-2 flex gap-2" data-leave-guard>@csrf
                        <input type="hidden" name="target_type" value="campaign"><input type="hidden" name="target_id" value="{{ $c->id }}"><input type="hidden" name="decision" value="changes">
                        <textarea class="input min-h-[60px] py-2" name="body" required placeholder="Cần sửa gì?" aria-label="Cần sửa gì"></textarea>
                        <button class="btn btn-sm btn-primary self-start">Gửi</button>
                    </form>
                @endif

                <details class="mt-4" @if ($thread->whereNull('resolved_at')->isNotEmpty()) open @endif>
                    <summary class="cursor-pointer text-xs text-accent">Góp ý ({{ $thread->count() }}{{ $thread->whereNull('resolved_at')->count() ? ', '.$thread->whereNull('resolved_at')->count().' chưa xử lý' : '' }})</summary>
                    <div class="mt-2">@include('mktplan::partials.comments', ['comments' => $thread, 'type' => 'campaign', 'id' => $c->id])</div>
                </details>
            </article>
        @endforeach
    </div>
@endforeach
@endsection
