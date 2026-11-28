@extends('layouts.guest', ['title' => 'Quên mật khẩu'])
@section('content')
    <h1 class="text-xl font-semibold tracking-tight">Quên mật khẩu</h1>
    <p class="text-ink-2 mt-1 mb-6">Nhập email, chúng tôi sẽ gửi liên kết đặt lại mật khẩu.</p>
    @include('partials.flash')
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div>
            <label class="label" for="email">Email</label>
            <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        </div>
        <button class="btn btn-primary w-full justify-center h-9">Gửi liên kết</button>
        <a href="{{ route('login') }}" class="block text-center text-[13px] text-ink-2 hover:text-accent">Quay lại đăng nhập</a>
    </form>
@endsection
