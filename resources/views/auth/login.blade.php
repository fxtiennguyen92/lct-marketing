@extends('layouts.guest', ['title' => 'Đăng nhập'])
@section('content')
    <h1 class="text-xl font-semibold tracking-tight">Đăng nhập</h1>
    <p class="text-ink-2 mt-1 mb-6">Dùng tài khoản do quản trị viên cấp.</p>
    @include('partials.flash')
    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf
        <div>
            <label class="label" for="email">Email</label>
            <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        </div>
        <div>
            <label class="label" for="password">Mật khẩu</label>
            <input class="input" id="password" type="password" name="password" required autocomplete="current-password">
        </div>
        {{-- "Quên mật khẩu?" đặt sau nút Đăng nhập để phím Tab đi email → mật khẩu → ghi nhớ → đăng nhập --}}
        <div>
            <label class="flex items-center gap-2 text-[13px] text-ink-2">
                <input type="checkbox" name="remember" class="accent-[var(--accent)]"> Ghi nhớ đăng nhập
            </label>
        </div>
        <button class="btn btn-primary w-full justify-center h-9">Đăng nhập</button>
        <p class="text-center"><a href="{{ route('password.request') }}" class="text-[13px] text-ink-2 hover:text-accent">Quên mật khẩu?</a></p>
    </form>
@endsection
