{{--
    Khu vực làm việc của công ty đang chọn: menu trái (Dashboard + các module được bật) + nội dung.
    Trang con dùng: @extends('layouts.company', ['title' => '…'])  …  @section('page') … @endsection
--}}
@extends('layouts.app', ['title' => $title ?? 'Dashboard'])
@section('content')
@php($companyNav = \App\Support\CompanyNav::for(auth()->user(), $currentCompany ?? app(\App\Models\Company::class)))
<div x-data="sideNav('company')" :class="gridClass" class="lg:grid lg:gap-6 items-start">
    <x-side-nav :top="$companyNav['top']" :groups="$companyNav['groups']" aria-label="Khu vực công ty" />
    <div class="min-w-0">
        @yield('page')
    </div>
</div>
@endsection
