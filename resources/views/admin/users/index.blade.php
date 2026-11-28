@extends('layouts.app', ['title' => 'Người dùng'])
@section('content')
<div class="flex items-center gap-3 mb-5">
    <div>
        <h1 class="text-xl font-semibold tracking-tight">Người dùng</h1>
        <p class="text-[13px] text-ink-2 mt-0.5">Quản trị và quản lý xem được mọi công ty. Người dùng thường chỉ xem công ty được gán.</p>
    </div>
    <a href="{{ route('admin.users.create') }}" class="btn btn-primary ml-auto"><i class="ti ti-plus"></i>Thêm người dùng</a>
</div>
@include('partials.flash')
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Tên</th><th>Email</th><th>Vai trò</th><th>Công ty</th><th>Đăng nhập gần nhất</th><th></th></tr></thead>
        <tbody>
        @foreach ($users as $u)
            <tr>
                <td class="font-medium">{{ $u->name }} @unless($u->is_active)<span class="badge ml-1">Đã khoá</span>@endunless</td>
                <td class="text-ink-2">{{ $u->email }}</td>
                <td><span class="badge {{ $u->isStaff() ? 'badge-accent' : '' }}">{{ $u->role->label() }}</span></td>
                <td class="text-ink-2 max-w-[260px] truncate">{{ $u->isStaff() ? 'Tất cả' : ($u->companies->pluck('name')->join(', ') ?: '—') }}</td>
                <td class="text-ink-2 num">{{ $u->last_login_at?->format('d/m/Y H:i') ?? '—' }}</td>
                <td class="text-right"><a href="{{ route('admin.users.edit', $u) }}" class="btn btn-ghost btn-sm">Sửa</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
