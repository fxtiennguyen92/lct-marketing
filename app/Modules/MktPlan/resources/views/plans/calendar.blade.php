@extends('layouts.company', ['title' => 'Lịch nội dung · '.$plan->title])
@section('page')
@php($staff = auth()->user()->isStaff())
@php($editable = $staff && $plan->isEditable())
@php($P = \App\Modules\MktPlan\Models\Post::class)
@php($Cm = \App\Modules\MktPlan\Models\Campaign::class)
@php($ym = $month->format('Y-m'))
@php($missingDrafts = $posts->filter(fn ($p) => filled($p->title) && blank($p->body))->count())
@php($dupIds = collect($check['duplicates'])->flatten()->all())
@include('mktplan::partials.header', ['heading' => 'Lịch nội dung', 'plan' => $plan])

<div x-data="mktCalendar({ build: @js(route('mktplan.calendar.build', $plan)), draft: @js(route('mktplan.calendar.draft', $plan)), month: @js($ym) })">

{{-- Chọn tháng --}}
<div class="flex flex-wrap items-center gap-2 mb-4">
    <div class="flex gap-1 overflow-x-auto">
        @foreach ($plan->monthList() as $m)
            @php($k = $m->format('Y-m'))
            <a href="{{ route('mktplan.plans.calendar', [$plan, 'month' => $k, 'view' => $view]) }}"
               class="shrink-0 rounded-md px-3 py-1.5 text-[13px] {{ $k === $ym ? 'bg-accent text-on-accent font-medium' : 'bg-surface border border-line text-ink-2 hover:text-ink' }}">
                {{ $m->format('m/Y') }}@if ($monthsWithPosts[$k] ?? 0)<span class="ml-1 text-[11px] opacity-75">{{ $monthsWithPosts[$k] }}</span>@endif
            </a>
        @endforeach
    </div>
    <div class="segmented ml-auto">
        <a href="{{ route('mktplan.plans.calendar', [$plan, 'month' => $ym, 'view' => 'grid']) }}" class="inline-flex items-center gap-1 h-7 px-2.5 rounded-md text-[13px] {{ $view === 'grid' ? 'bg-surface text-ink shadow-sm' : 'text-ink-2' }}"><i class="ti ti-calendar-month"></i>Lịch</a>
        <a href="{{ route('mktplan.plans.calendar', [$plan, 'month' => $ym, 'view' => 'list']) }}" class="inline-flex items-center gap-1 h-7 px-2.5 rounded-md text-[13px] {{ $view === 'list' ? 'bg-surface text-ink shadow-sm' : 'text-ink-2' }}"><i class="ti ti-list"></i>Danh sách</a>
    </div>
    <a href="{{ route('mktplan.plans.calendar.csv', [$plan, 'month' => $ym]) }}" class="btn btn-sm"><i class="ti ti-file-spreadsheet"></i>CSV tháng</a>
</div>

{{-- Công cụ của Quản lý --}}
@if ($editable)
    <section class="card p-4 mb-4">
        <div class="flex flex-wrap items-center gap-3">
            <div class="text-[13px] text-ink-2">
                Nhịp đăng:
                @foreach ($cadence as $ch => $n)
                    <span class="badge ml-1"><i class="ti {{ $P::CHANNELS[$ch]['icon'] ?? '' }}"></i>{{ $n }} bài/{{ $ch === 'blog' ? 'tháng' : 'tuần' }}</span>
                @endforeach
            </div>
            <div class="ml-auto flex flex-wrap items-center gap-2">
                <button type="button" class="btn btn-sm btn-primary" @click="buildMonth({{ $posts->isNotEmpty() ? 'true' : 'false' }})" :disabled="busy" @disabled(! $aiReady)>
                    <i class="ti" :class="busy ? 'ti-loader-2 animate-spin' : 'ti-sparkles'"></i>{{ $posts->isEmpty() ? 'Tạo lịch tháng '.$month->format('m/Y') : 'Tạo lại lịch tháng' }}
                </button>
                @if ($missingDrafts)
                    <button type="button" class="btn btn-sm" @click="draftAll()" :disabled="busy" @disabled(! $aiReady)><i class="ti ti-writing"></i>Viết nháp {{ $missingDrafts }} bài còn lại</button>
                @endif
            </div>
        </div>
        <p x-show="progress" x-cloak class="mt-3 text-[13px] text-accent" x-text="progress"></p>
        <p x-show="error" x-cloak class="mt-3 text-[13px] text-danger" x-text="error"></p>
        @unless ($aiReady)<p class="mt-2 text-xs text-warning"><i class="ti ti-alert-triangle"></i> Chưa có API key Gemini.</p>@endunless

        <div class="mt-3 flex flex-wrap gap-2">
            <details class="text-[13px]">
                <summary class="cursor-pointer text-accent text-xs">Đổi nhịp đăng</summary>
                <form method="POST" action="{{ route('mktplan.plans.cadence', $plan) }}" class="mt-2 flex flex-wrap items-end gap-3" data-leave-guard>@csrf @method('PUT')
                    @foreach ($cadence as $ch => $n)
                        <div><label class="label" for="cad-{{ $ch }}">{{ $P::CHANNELS[$ch]['label'] ?? $ch }} ({{ $ch === 'blog' ? 'bài/tháng' : 'bài/tuần' }})</label><input class="input num w-24" type="number" min="0" max="{{ $ch === 'blog' ? 20 : 14 }}" id="cad-{{ $ch }}" name="cadence[{{ $ch }}]" value="{{ $n }}"></div>
                    @endforeach
                    <button class="btn btn-sm">Lưu nhịp đăng</button>
                </form>
            </details>
            <details class="text-[13px]">
                <summary class="cursor-pointer text-accent text-xs">Thêm bài thủ công</summary>
                <form method="POST" action="{{ route('mktplan.posts.store', $plan) }}" class="mt-2 flex flex-wrap items-end gap-3" data-leave-guard>@csrf
                    <div><label class="label" for="np-ch">Kênh</label><select class="select w-auto" id="np-ch" name="channel">@foreach (array_keys($cadence) as $ch)<option value="{{ $ch }}">{{ $P::CHANNELS[$ch]['label'] ?? $ch }}</option>@endforeach</select></div>
                    <div><label class="label" for="np-at">Ngày giờ đăng</label><input class="input w-auto" type="datetime-local" id="np-at" name="publish_at" required value="{{ $month->setTime(20, 0)->format('Y-m-d\TH:i') }}"></div>
                    <div class="min-w-[240px] flex-1"><label class="label" for="np-title">Chủ đề</label><input class="input" id="np-title" name="title" required maxlength="255"></div>
                    <button class="btn btn-sm">Thêm bài</button>
                </form>
            </details>
        </div>
    </section>
@endif

{{-- Kiểm tra tỷ lệ nội dung và trùng chủ đề --}}
@if ($posts->isNotEmpty())
    <div class="flex flex-wrap gap-2 mb-4 text-[13px]">
        @foreach ($check['mix'] as $ch => $m)
            <span class="badge {{ $m['ok'] ? 'badge-success' : 'badge-warning' }}" title="Giá trị / chia sẻ / bán hàng">
                <i class="ti {{ $P::CHANNELS[$ch]['icon'] }}"></i>Tỷ lệ {{ $m['target'] }}: {{ $m['actual']['value'] }}/{{ $m['actual']['other'] }}/{{ $m['actual']['sell'] }}%{{ $m['ok'] ? '' : ' · lệch' }}
            </span>
        @endforeach
        @if ($check['duplicates'])
            <span class="badge badge-warning"><i class="ti ti-copy"></i>{{ count($check['duplicates']) }} cặp bài trùng chủ đề trong 2 tuần</span>
        @endif
        <span class="badge">{{ $posts->count() }} bài · {{ $posts->filter->hasDraft()->count() }} đã có nháp</span>
    </div>
@endif

@if ($posts->isEmpty())
    <div class="card p-10 text-center text-ink-2">
        <i class="ti ti-calendar-event text-3xl text-ink-3"></i>
        <p class="mt-2">Tháng {{ $month->format('m/Y') }} chưa có lịch.{{ $editable ? ' Bấm "Tạo lịch tháng" để AI xếp bài và viết nháp.' : '' }}</p>
    </div>
@elseif ($view === 'list')
    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>Ngày</th><th>Kênh</th><th>Chủ đề</th><th>Loại</th><th>Định dạng</th><th>Chiến dịch</th><th>Trạng thái</th></tr></thead>
            <tbody>
                @foreach ($posts as $p)
                    <tr class="cursor-pointer" @click="open(@js(route('mktplan.posts.show', [$plan, $p])))">
                        <td class="whitespace-nowrap num">{{ $p->publish_at->format('d/m H:i') }}</td>
                        <td class="whitespace-nowrap"><i class="ti {{ $P::CHANNELS[$p->channel]['icon'] }} text-ink-3"></i> {{ $P::CHANNELS[$p->channel]['label'] }}</td>
                        <td class="min-w-[260px]">{{ $p->title ?: '(chưa có chủ đề)' }} @if (in_array($p->id, $dupIds))<span class="badge badge-warning">trùng</span>@endif</td>
                        <td class="whitespace-nowrap">{{ $P::MIX[$p->mix] }} · {{ strtoupper($p->funnel) }}</td>
                        <td class="whitespace-nowrap">{{ $P::FORMATS[$p->format]['label'] }}</td>
                        <td class="max-w-[200px] truncate">{{ $p->campaign?->name }}</td>
                        <td class="whitespace-nowrap">
                            {!! $p->hasDraft() ? '<span class="badge badge-success">Có nháp</span>' : '<span class="badge">Chưa viết</span>' !!}
                            @if ($plan->status !== 'draft')<span class="badge {{ $Cm::REVIEW[$p->review_status]['badge'] }}">{{ $Cm::REVIEW[$p->review_status]['label'] }}</span>@endif
                            @if ($openComments[$p->id] ?? 0)<span class="badge badge-warning"><i class="ti ti-message"></i>{{ $openComments[$p->id] }}</span>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@else
    {{-- Lịch tháng: tuần bắt đầu từ thứ 2 --}}
    @php($byDay = $posts->groupBy(fn ($p) => $p->publish_at->format('Y-m-d')))
    @php($gridStart = $month->startOfWeek(\Carbon\CarbonInterface::MONDAY))
    @php($gridEnd = $month->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SUNDAY))
    <div class="card overflow-x-auto">
        <div class="grid grid-cols-7 min-w-[860px] text-[12px]">
            @foreach (['Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7', 'Chủ nhật'] as $d)
                <div class="px-2 py-2 text-ink-3 font-medium border-b border-line">{{ $d }}</div>
            @endforeach
            @for ($day = $gridStart; $day <= $gridEnd; $day = $day->addDay())
                @php($inMonth = $day->month === $month->month)
                <div class="min-h-[118px] p-1.5 border-b border-r border-line {{ $inMonth ? '' : 'bg-surface-2/60' }} {{ $day->isToday() ? 'bg-accent-soft' : '' }}">
                    <div class="text-[11px] {{ $inMonth ? 'text-ink-2' : 'text-ink-3' }} mb-1 num">{{ $day->format('d') }}</div>
                    @foreach ($byDay[$day->format('Y-m-d')] ?? [] as $p)
                        <button type="button" @click="open(@js(route('mktplan.posts.show', [$plan, $p])))"
                                class="w-full text-left mb-1 rounded px-1.5 py-1 border border-line bg-surface hover:border-line-strong {{ in_array($p->id, $dupIds) ? 'ring-1 ring-warning' : '' }}">
                            <span class="flex items-center gap-1 text-[11px] text-ink-3">
                                <i class="ti {{ $P::CHANNELS[$p->channel]['icon'] }}"></i>{{ $p->publish_at->format('H:i') }}
                                @if ($p->mix === 'sell')<span class="text-accent">· Bán</span>@endif
                                <span class="ml-auto flex items-center gap-1">
                                    @if ($openComments[$p->id] ?? 0)<i class="ti ti-message text-warning" title="Góp ý chưa xử lý"></i>@endif
                                    @if ($plan->status !== 'draft' && $p->review_status !== 'pending')<i class="ti {{ $p->review_status === 'approved' ? 'ti-check text-success' : 'ti-alert-circle text-warning' }}"></i>@endif
                                    <span class="w-1.5 h-1.5 rounded-full {{ $p->hasDraft() ? 'bg-success' : 'bg-surface-3' }}" title="{{ $p->hasDraft() ? 'Đã có nháp' : 'Chưa viết' }}"></span>
                                </span>
                            </span>
                            <span class="block leading-snug line-clamp-2 text-ink">{{ $p->title ?: '(chưa có chủ đề)' }}</span>
                        </button>
                    @endforeach
                </div>
            @endfor
        </div>
    </div>
@endif

{{-- Popup bài đăng --}}
<template x-teleport="body">
    <div x-show="postOpen" x-cloak class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center sm:p-6" @keydown.escape.window="postOpen && close()" role="dialog" aria-modal="true" aria-labelledby="post-title">
        <div class="absolute inset-0 bg-black/40" @click="close()"></div>
        <div id="post-panel" class="relative card w-full sm:max-w-5xl max-h-[94vh] sm:max-h-[90vh] flex flex-col overflow-hidden rounded-b-none sm:rounded-lg shadow-2xl" x-show="postOpen" x-transition x-html="postHtml"></div>
    </div>
</template>
</div>
@endsection
