@extends('layouts.guest', ['title' => 'Đặt mật khẩu mới'])
@section('content')
    <h1 class="text-xl font-semibold tracking-tight">Đặt mật khẩu mới</h1>
    <p class="text-ink-2 mt-1 mb-6">Bạn đang dùng mật khẩu tạm do quản trị viên cấp. Hãy đặt mật khẩu của riêng bạn để tiếp tục.</p>
    @include('partials.flash')
    <form method="POST" action="{{ route('password.change.update') }}" class="space-y-4" x-data="busyForm" @submit="submit($event)" @pageshow.window="reset()" :class="busy && 'is-busy'">
        @csrf @method('PUT')
        <div>
            <label class="label">Tài khoản</label>
            <p class="text-[14px] font-medium">{{ auth()->user()->email }}</p>
        </div>
        <div>
            <label class="label" for="password">Mật khẩu mới</label>
            <x-password-input id="password" name="password" required autofocus autocomplete="new-password" />
            <p class="help">Tối thiểu 8 ký tự, khác mật khẩu tạm.</p>
        </div>
        <div>
            <label class="label" for="password_confirmation">Nhập lại mật khẩu mới</label>
            <x-password-input id="password_confirmation" name="password_confirmation" required autocomplete="new-password" />
        </div>
        <x-submit-button class="w-full justify-center h-9" busy-label="Đang lưu…">Lưu và tiếp tục</x-submit-button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf
        <button class="text-[13px] text-ink-2 hover:text-accent">Đăng xuất</button>
    </form>
@endsection
