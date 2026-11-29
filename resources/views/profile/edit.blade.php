@extends('layouts.app', ['title' => 'Đổi mật khẩu'])
@section('content')
<div class="max-w-md">
    <h1 class="text-xl font-semibold tracking-tight mb-5">Đổi mật khẩu</h1>
    @include('partials.flash')
    <form method="POST" action="{{ route('profile.password') }}" class="card p-5 space-y-4">
        @csrf @method('PUT')
        <div>
            <label class="label" for="current_password">Mật khẩu hiện tại</label>
            <input class="input" id="current_password" name="current_password" type="password" required autocomplete="current-password">
        </div>
        <div>
            <label class="label" for="password">Mật khẩu mới</label>
            <input class="input" id="password" name="password" type="password" required autocomplete="new-password">
            <p class="help">Tối thiểu 8 ký tự.</p>
        </div>
        <div>
            <label class="label" for="password_confirmation">Nhập lại mật khẩu mới</label>
            <input class="input" id="password_confirmation" name="password_confirmation" type="password" required>
        </div>
        <button class="btn btn-primary">Lưu mật khẩu</button>
    </form>
</div>
@endsection
