@extends('layouts.guest', ['title' => 'Đặt lại mật khẩu'])
@section('content')
    <h1 class="text-xl font-semibold tracking-tight mb-6">Đặt lại mật khẩu</h1>
    @include('partials.flash')
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div>
            <label class="label" for="email">Email</label>
            <input class="input" id="email" type="email" name="email" value="{{ old('email', $email) }}" required>
        </div>
        <div>
            <label class="label" for="password">Mật khẩu mới</label>
            <input class="input" id="password" type="password" name="password" required autocomplete="new-password">
            <p class="help">Tối thiểu 8 ký tự.</p>
        </div>
        <div>
            <label class="label" for="password_confirmation">Nhập lại mật khẩu</label>
            <input class="input" id="password_confirmation" type="password" name="password_confirmation" required>
        </div>
        <button class="btn btn-primary w-full justify-center h-9">Đặt lại mật khẩu</button>
    </form>
@endsection
