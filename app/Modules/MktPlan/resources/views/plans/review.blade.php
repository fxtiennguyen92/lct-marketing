@extends('layouts.company', ['title' => 'Duyệt & góp ý · '.$plan->title])
@section('page')
@php($staff = auth()->user()->isStaff())
@php($Cm = \App\Modules\MktPlan\Models\Campaign::class)
@include('mktplan::partials.header', ['heading' => 'Duyệt & góp ý', 'plan' => $plan])

<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 mb-5">
    @foreach (['campaigns' => 'Chiến dịch', 'posts' => 'Bài đăng'] as $k => $label)
        @php($s = $stats[$k])
        <div class="card p-4">
            <p class="text-xs text-ink-3">{{ $label }}</p>
            <p class="mt-1 text-[13px]"><span class="text-success font-semibold">{{ $s['approved'] ?? 0 }}</span> đã duyệt · <span class="text-warning font-semibold">{{ $s['changes'] ?? 0 }}</span> cần sửa · {{ $s['pending'] ?? 0 }} chờ</p>
        </div>
    @endforeach
    <div class="card p-4"><p class="text-xs text-ink-3">Góp ý chưa xử lý</p><p class="mt-1 text-lg font-semibold">{{ $comments->whereNull('resolved_at')->count() }}</p></div>
    <div class="card p-4"><p class="text-xs text-ink-3">Trạng thái</p><p class="mt-1 text-[13px]">{{ $plan->statusLabel() }}{{ $plan->version > 1 ? ' · bản '.$plan->version : '' }}</p></div>
</div>

@if ($plan->status === 'draft')
    <div class="card p-6 text-center text-ink-2 mb-5">{{ $staff ? 'Kế hoạch chưa gửi khách. Bấm "Gửi khách duyệt" ở thanh trên khi đã sẵn sàng. Khách sẽ thấy menu Plan Marketing, duyệt cả kế hoạch hoặc từng chiến dịch, từng bài và bình luận.' : 'Kế hoạch chưa được gửi.' }}</div>
@endif

<section class="card">
    <h2 class="px-4 pt-4 pb-2 font-semibold text-[15px]">Tất cả góp ý</h2>
    @php($groups = $comments->sortByDesc(fn ($c) => [$c->resolved_at ? 0 : 1, $c->created_at])->groupBy(fn ($c) => $c->target_type.':'.$c->target_id))
    @forelse ($groups as $key => $list)
        @php([$type, $id] = explode(':', $key))
        @php($first = $list->first())
        <div class="px-4 py-3 border-t border-line">
            <div class="flex items-center gap-2 mb-2 text-[13px]">
                @if ($type === 'plan')
                    <i class="ti ti-target-arrow text-ink-3"></i><a class="font-medium hover:text-accent" href="{{ route('mktplan.plans.show', $plan) }}">Kế hoạch (góp ý chung)</a>
                @elseif ($type === 'campaign')
                    <i class="ti ti-speakerphone text-ink-3"></i><a class="font-medium hover:text-accent" href="{{ route('mktplan.plans.campaigns', $plan) }}#campaign-{{ $id }}">Chiến dịch: {{ $campaigns[$id]->name ?? 'đã xoá' }}</a>
                    @isset($campaigns[$id])<span class="badge {{ $Cm::REVIEW[$campaigns[$id]->review_status]['badge'] }}">{{ $Cm::REVIEW[$campaigns[$id]->review_status]['label'] }}</span>@endisset
                @else
                    @php($post = $posts[$id] ?? null)
                    <i class="ti ti-calendar-event text-ink-3"></i>
                    @if ($post)<a class="font-medium hover:text-accent" href="{{ route('mktplan.plans.calendar', [$plan, 'month' => $post->month->format('Y-m')]) }}">Bài {{ $post->publish_at->format('d/m') }}: {{ $post->title }}</a>
                        <span class="badge {{ $Cm::REVIEW[$post->review_status]['badge'] }}">{{ $Cm::REVIEW[$post->review_status]['label'] }}</span>
                    @else<span>Bài đã xoá</span>@endif
                @endif
            </div>
            @include('mktplan::partials.comments', ['comments' => $list->sortBy('created_at'), 'type' => $type, 'id' => $type === 'plan' ? null : (int) $id])
        </div>
    @empty
        <p class="px-4 pb-4 text-[13px] text-ink-3">Chưa có góp ý nào.</p>
    @endforelse
</section>
@endsection
