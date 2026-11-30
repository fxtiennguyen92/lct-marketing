@extends('layouts.guest', ['title' => 'Quên mật khẩu'])
@section('content')
    <h1 class="text-xl font-semibold tracking-tight">Quên mật khẩu</h1>
    <p class="text-ink-2 mt-1 mb-6">Nhập email, chúng tôi sẽ gửi liên kết đặt lại mật khẩu.</p>
    @include('partials.flash')
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4" x-data="busyForm" @submit="submit($event)" @pageshow.window="reset()" :class="busy && 'is-busy'">
        @csrf
        <div>
            <label class="label" for="email">Email</label>
            <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
        </div>
        <x-submit-button class="w-full justify-center h-9" busy-label="Đang gửi…">Gửi liên kết</x-submit-button>
        <a href="{{ route('login') }}" class="block text-center text-[13px] text-ink-2 hover:text-accent">Quay lại đăng nhập</a>
    </form>
@endsection
