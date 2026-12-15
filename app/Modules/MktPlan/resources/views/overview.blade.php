@extends('layouts.company', ['title' => 'Plan Marketing'])
@section('page')
@include('mktplan::partials.header', ['heading' => 'Plan Marketing', 'sub' => 'Kế hoạch marketing dài hạn cho Facebook, LinkedIn và Blog. Quản lý lập, khách duyệt và góp ý.', 'plan' => null])

@php($c = $completeness)
<div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_340px] items-start">
    <div class="space-y-5">
        {{-- Bước 1: Brief --}}
        <section class="card">
            <header class="px-4 py-3 border-b border-line flex items-center gap-3">
                <span class="w-8 h-8 rounded-md flex items-center justify-center bg-accent-soft text-accent"><i class="ti ti-id-badge-2 text-lg"></i></span>
                <div class="min-w-0">
                    <h2 class="font-semibold text-[14px]">Bước 1 · Brief &amp; persona</h2>
                    <p class="text-xs text-ink-3">Thông tin doanh nghiệp, khách hàng mục tiêu và định hướng nội dung. Kế hoạch được tạo từ brief này.</p>
                </div>
                <a href="{{ route('mktplan.brief.edit') }}" class="btn btn-sm {{ $c['ready'] ? '' : 'btn-primary' }} ml-auto">{{ $brief ? 'Mở brief' : 'Bắt đầu' }}</a>
            </header>
            <div class="p-4">
                <div class="flex items-baseline gap-2">
                    <span class="text-2xl font-semibold num {{ $c['ready'] ? 'text-success' : '' }}">{{ $c['percent'] }}%</span>
                    <span class="text-[13px] text-ink-2">{{ $c['ready'] ? 'Brief đã đủ thông tin để tạo kế hoạch.' : 'đủ thông tin' }}</span>
                </div>
                <div class="mt-2 h-1.5 rounded-full bg-surface-3 overflow-hidden"><div class="h-full rounded-full {{ $c['ready'] ? 'bg-success' : 'bg-accent' }}" style="width: {{ $c['percent'] }}%"></div></div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    @foreach ($c['sections'] as $s)
                        <div class="rounded-md bg-surface-2 p-3">
                            <div class="flex items-center gap-2 text-[13px] font-medium">
                                <i class="ti {{ $s['missing'] ? 'ti-circle-dashed text-ink-3' : 'ti-circle-check text-success' }}"></i>{{ $s['label'] }}
                                <span class="ml-auto text-xs text-ink-3 num">{{ $s['done'] }}/{{ $s['total'] }}</span>
                            </div>
                            @if ($s['missing'])
                                <ul class="mt-1.5 text-xs text-ink-2 space-y-0.5">
                                    @foreach (array_slice($s['missing'], 0, 3) as $m)<li>· {{ $m }}</li>@endforeach
                                    @if (count($s['missing']) > 3)<li class="text-ink-3">và {{ count($s['missing']) - 3 }} mục khác</li>@endif
                                </ul>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Kế hoạch mới nhất --}}
        <section class="card">
            <header class="px-4 py-3 border-b border-line flex items-center gap-3">
                <span class="w-8 h-8 rounded-md flex items-center justify-center bg-accent-soft text-accent"><i class="ti ti-target-arrow text-lg"></i></span>
                <div class="min-w-0">
                    <h2 class="font-semibold text-[14px]">Bước 2–6 · Kế hoạch, chiến dịch, lịch, ngân sách, duyệt</h2>
                    <p class="text-xs text-ink-3">{{ $planCount ? $planCount.' kế hoạch' : 'Chưa có kế hoạch' }}. Độ dài 1–12 tháng, khung SOSTAC, chiến dịch Hero – Hub – Help, AI viết nháp từng bài.</p>
                </div>
                <a href="{{ route('mktplan.plans.create') }}" class="btn btn-sm {{ $c['ready'] && ! $plan ? 'btn-primary' : '' }} ml-auto"><i class="ti ti-plus"></i>Tạo kế hoạch</a>
            </header>
            @if ($plan)
                @php($st = \App\Modules\MktPlan\Models\Plan::STATUSES[$plan->status])
                <div class="p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ route('mktplan.plans.show', $plan) }}" class="font-semibold hover:text-accent">{{ $plan->title }}</a>
                        <span class="badge {{ $st['badge'] }}">{{ $st['label'] }}</span>
                        <span class="text-xs text-ink-3">{{ $plan->periodLabel() }}</span>
                    </div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ([
                            ['ti-speakerphone', 'Chiến dịch', $plan->campaigns_count, route('mktplan.plans.campaigns', $plan)],
                            ['ti-calendar-event', 'Bài trong lịch', $plan->posts_count, route('mktplan.plans.calendar', $plan)],
                            ['ti-currency-dong', 'Ngân sách', 'Xem', route('mktplan.plans.budget', $plan)],
                            ['ti-message-check', 'Góp ý của khách chưa xử lý', $openComments, route('mktplan.plans.review', $plan)],
                        ] as [$icon, $label, $value, $href])
                            <a href="{{ $href }}" class="rounded-md bg-surface-2 p-3 hover:bg-surface-3 block">
                                <span class="text-xs text-ink-3 flex items-center gap-1.5"><i class="ti {{ $icon }}"></i>{{ $label }}</span>
                                <span class="block mt-1 text-lg font-semibold num {{ $label === 'Góp ý của khách chưa xử lý' && $value ? 'text-warning' : '' }}">{{ $value }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @else
                <p class="p-4 text-[13px] text-ink-2">Khi brief đã đủ, bấm "Tạo kế hoạch": chọn độ dài, tháng bắt đầu, mục tiêu Định hướng hoặc Có KPI, ngân sách Cố định hoặc Ước tính. AI soạn kế hoạch và chiến dịch trong 1–2 phút.</p>
            @endif
        </section>
    </div>

    <aside class="space-y-3 xl:sticky xl:top-20">
        @if ($brief && $brief->personas->isNotEmpty())
            <section class="card p-4">
                <h2 class="font-semibold text-[14px] mb-2">Persona</h2>
                <ul class="space-y-2">
                    @foreach ($brief->personas as $p)
                        <li><a href="{{ route('mktplan.personas.edit', $p) }}" class="flex items-center gap-2 text-[13px] hover:text-accent">
                            <i class="ti ti-user-circle text-ink-3"></i><span class="truncate">{{ $p->name }}</span>
                            @if ($p->is_primary)<span class="badge badge-accent ml-auto">Chính</span>@endif
                        </a></li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if ($unpricedRates && auth()->user()->isAdmin())
            <section class="card p-4 text-[13px]">
                <p class="flex items-start gap-2"><i class="ti ti-alert-triangle text-warning mt-0.5"></i><span>Bảng đơn giá còn {{ $unpricedRates }} hạng mục chưa có giá. Cần nhập trước khi tính chi phí kế hoạch.</span></p>
                <a href="{{ route('mktplan.admin.config') }}#rates" class="btn btn-sm mt-3"><i class="ti ti-currency-dong"></i>Nhập đơn giá</a>
            </section>
        @endif
        <section class="card p-4 text-[13px] text-ink-2">
            <h2 class="font-semibold text-[14px] text-ink mb-1">Kênh trong kế hoạch</h2>
            @if ($brief?->channels)
                <div class="flex flex-wrap gap-1.5 mt-2">
                    @foreach ($brief->channels as $ch)
                        <span class="badge"><i class="ti {{ \App\Modules\MktPlan\Support\BriefOptions::CHANNELS[$ch]['icon'] }}"></i>{{ \App\Modules\MktPlan\Support\BriefOptions::CHANNELS[$ch]['label'] }}</span>
                    @endforeach
                </div>
            @else
                <p>Chưa chọn kênh. Chọn ở phần đầu của brief.</p>
            @endif
        </section>
    </aside>
</div>
@endsection
