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
            <div>
                <label class="label" for="password">Mật khẩu</label>
                <input class="input" id="password" name="password" type="password" autocomplete="new-password" {{ $user->exists ? '' : 'required' }}>
                <p class="help">{{ $user->exists ? 'Bỏ trống nếu không đổi.' : 'Tối thiểu 8 ký tự.' }}</p>
            </div>
            <div>
                <label class="label" for="role">Vai trò</label>
                <select class="select" id="role" name="role" x-model="role">
                    @foreach ($roles as $r)
                        <option value="{{ $r->value }}">{{ $r->label() }}</option>
                    @endforeach
                </select>
            </div>
        </div>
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
        <div class="flex items-center gap-2 pt-2 border-t border-line">
            <button class="btn btn-primary">Lưu</button>
            <a href="{{ route('admin.users.index') }}" class="btn btn-ghost">Huỷ</a>
        </div>
    </form>
    @if ($user->exists && ! $user->is(auth()->user()))
        <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="mt-6" onsubmit="return confirm('Xoá tài khoản {{ $user->email }}?')">
            @csrf @method('DELETE')
            <button class="btn btn-ghost btn-danger"><i class="ti ti-trash"></i>Xoá tài khoản</button>
        </form>
    @endif
</div>
@endsection
