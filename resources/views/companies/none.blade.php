@extends('layouts.guest', ['title' => 'Chưa có công ty'])
@section('content')
    <h1 class="text-xl font-semibold tracking-tight">Chưa được gán công ty</h1>
    <p class="text-ink-2 mt-1 mb-6">Tài khoản của bạn chưa được gán vào công ty nào. Liên hệ quản lý để được cấp quyền xem dashboard.</p>
    <form method="POST" action="{{ route('logout') }}">@csrf
        <button class="btn">Đăng xuất</button>
    </form>
@endsection
