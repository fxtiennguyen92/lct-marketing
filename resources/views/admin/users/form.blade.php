@extends('layouts.app', ['title' => $user->exists ? 'Sửa người dùng' : 'Thêm người dùng'])
@section('content')
<div class="max-w-2xl" x-data="{ role: @js(old('role', $user->role?->value ?? 'user')) }">
    <a href="{{ route('admin.users.index') }}" class="text-[13px] text-ink-2 hover:text-ink inline-flex items-center gap-1 mb-3"><i class="ti ti-arrow-left"></i>Người dùng</a>
    <h1 class="text-xl font-semibold tracking-tight mb-5">{{ $user->exists ? $user->name : 'Thêm người dùng' }}</h1>
    @include('partials.flash')
    <form method="POST" action="{{ $user->exists ? route('admin.users.update', $user) : route('admin.users.store') }}" class="card p-5 space-y-5">
        @csrf
        @if ($user->exists) @method('PUT') @endif
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label" for="name">Họ tên</label>
                <input class="input" id="name" name="name" value="{{ old('name', $user->name) }}" required>
            </div>
            <div>
                <label class="label" for="email">Email</label>
                <input class="input" id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required>
            </div>
            @if ($user->exists)
                <div>
                    <label class="label" for="password">Mật khẩu mới</label>
                    <x-password-input id="password" name="password" autocomplete="new-password" />
                    <p class="help">Bỏ trống nếu không đổi.</p>
                </div>
            @endif
            <div>
                <label class="label" for="role">Vai trò</label>
                <select class="select" id="role" name="role" x-model="role">
                    @foreach ($roles as $r)
                        <option value="{{ $r->value }}">{{ $r->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        @unless ($user->exists)
            {{-- Mật khẩu kiểu Google Workspace: tạo tự động hoặc tự đặt --}}
            <div x-data="{ mode: @js(old('password_mode', 'auto')) }">
                <span class="label">Mật khẩu</span>
                <div class="flex flex-wrap gap-x-5 gap-y-2 text-[13px] mb-2">
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="password_mode" value="auto" x-model="mode" class="accent-[var(--accent)]"> Tạo tự động
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="radio" name="password_mode" value="manual" x-model="mode" class="accent-[var(--accent)]"> Tự đặt mật khẩu
                    </label>
                </div>
                <div x-show="mode === 'manual'" x-cloak class="max-w-sm">
                    <x-password-input id="password" name="password" autocomplete="new-password" x-bind:required="mode === 'manual'" />
                    <p class="help">Tối thiểu 8 ký tự.</p>
                </div>
                <p x-show="mode === 'auto'" class="help mt-0">Hệ thống tạo mật khẩu ngẫu nhiên 12 ký tự. Mật khẩu được gửi trong email, hoặc hiện một lần sau khi tạo để bạn tự gửi.</p>
            </div>
        @endunless
        <label class="flex items-start gap-2 text-[13px]">
            <input type="hidden" name="must_change_password" value="0">
            <input type="checkbox" name="must_change_password" value="1" @checked(old('must_change_password', $user->exists ? $user->must_change_password : true)) class="accent-[var(--accent)] mt-0.5">
            <span>{{ $user->exists ? 'Yêu cầu đổi mật khẩu ở lần đăng nhập tới' : 'Yêu cầu đổi mật khẩu ở lần đăng nhập đầu tiên' }}
                <span class="block text-ink-3">Người dùng phải đặt mật khẩu của riêng họ trước khi xem dashboard.</span></span>
        </label>
        <div x-show="role === 'user'" x-transition>
            <span class="label">Công ty được xem</span>
            @php($selected = old('companies', $user->companies?->pluck('id')->all() ?? []))
            <div class="grid sm:grid-cols-2 gap-1 max-h-60 overflow-auto rounded-md border border-line p-2">
                @foreach ($companies as $c)
                    <label class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-surface-2 text-[13px] cursor-pointer">
                        <input type="checkbox" name="companies[]" value="{{ $c->id }}" @checked(in_array($c->id, $selected)) class="accent-[var(--accent)]">
                        <span class="truncate">{{ $c->name }}</span>
                    </label>
                @endforeach
            </div>
            <p class="help">Nếu chọn nhiều công ty, người dùng sẽ chọn công ty sau khi đăng nhập.</p>
        </div>
        <p x-show="role !== 'user'" x-cloak class="text-[13px] text-ink-2">Quản trị và quản lý xem được mọi công ty và quản lý nguồn dữ liệu.</p>
        <label class="flex items-center gap-2 text-[13px]">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active)) class="accent-[var(--accent)]"> Cho phép đăng nhập
        </label>
        @if ($user->exists)
            <div class="flex items-center gap-2 pt-2 border-t border-line">
                <button class="btn btn-primary">Lưu</button>
                <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">Huỷ</a>
            </div>
        @else
            <div class="pt-2 border-t border-line space-y-3">
                @unless ($mailReady)
                    <p class="text-[13px] text-warning flex items-start gap-2"><i class="ti ti-alert-triangle mt-0.5"></i>
                        <span>Chưa cấu hình máy chủ gửi email (MAIL_MAILER trong .env), nên email sẽ không tới người nhận. Hãy dùng nút <b>Tạo</b> rồi tự gửi mật khẩu.</span></p>
                @endunless
                <div class="flex flex-wrap items-center gap-2">
                    <button name="send" value="1" class="btn btn-primary"><i class="ti ti-mail"></i>Tạo và gửi email</button>
                    <button name="send" value="0" class="btn">Tạo</button>
                    <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">Huỷ</a>
                </div>
            </div>
        @endif
    </form>
    @if ($user->exists && ! $user->is(auth()->user()))
        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="mt-6" onsubmit="return confirm('Xoá tài khoản {{ $user->email }}?')">
            @csrf @method('DELETE')
            <button class="btn btn-ghost btn-danger"><i class="ti ti-trash"></i>Xoá tài khoản</button>
        </form>
    @endif
</div>
@endsection
