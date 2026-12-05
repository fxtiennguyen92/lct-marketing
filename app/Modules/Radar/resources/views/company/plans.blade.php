@extends('layouts.company', ['title' => 'Kế hoạch tháng'])
@section('page')
@include('radar::company.header', ['heading' => 'Kế hoạch tháng', 'sub' => 'Khung nội dung cố định theo mùa vụ và trụ cột, kèm các ô dành cho trend được điền dần trong tháng.'])

@forelse (array_filter(['Tháng này' => $plan, 'Tháng sau' => $nextPlan]) as $title => $p)
    <section class="mb-6">
        <h2 class="font-semibold text-[14px] mb-2">{{ $title }} ({{ $p->month->format('m/Y') }})</h2>
        @include('radar::partials.plan', ['plan' => $p, 'days' => collect($p->items ?? [])->sortBy('date')->groupBy('date')])
    </section>
@empty
    <div class="card p-8 text-center text-ink-2 text-[13px]">Chưa có kế hoạch. Radar tự lập kế hoạch cho tháng sau vào cuối mỗi tháng.</div>
@endforelse
@endsection
