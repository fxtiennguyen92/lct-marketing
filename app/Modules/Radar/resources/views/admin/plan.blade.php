@extends('radar::admin.layout', ['title' => 'Kế hoạch '.$plan->month->format('m/Y')])
@section('radar')
<a href="{{ route('radar.admin.plans') }}" class="text-[13px] text-ink-2 hover:underline"><i class="ti ti-arrow-left"></i> Kế hoạch</a>
<h2 class="text-lg font-semibold mt-2 mb-3">{{ $plan->company?->name }} · tháng {{ $plan->month->format('m/Y') }}</h2>
@include('radar::partials.plan', ['plan' => $plan, 'days' => $days])
@endsection
