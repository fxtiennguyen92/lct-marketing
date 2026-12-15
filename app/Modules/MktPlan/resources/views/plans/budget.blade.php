@extends('layouts.company', ['title' => 'Ngân sách · '.$plan->title])
@section('page')
@include('mktplan::partials.header', ['heading' => 'Ngân sách', 'plan' => $plan])
@include('mktplan::plans._budget_tables')
@if (auth()->user()->isAdmin())
    <p class="mt-2 text-xs"><a class="text-accent hover:underline" href="{{ route('mktplan.admin.config') }}#rates">Sửa đơn giá và benchmark</a></p>
@endif
@endsection
