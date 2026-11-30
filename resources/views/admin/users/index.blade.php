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
@if ($cred = session('credentials'))
    {{-- Mật khẩu tự tạo chỉ hiện một lần --}}
    <div class="card p-4 mb-4 border-accent/40" x-data="{ copied: false }">
        <p class="text-[13px] font-medium mb-2 flex items-center gap-2"><i class="ti ti-key text-accent"></i>Thông tin đăng nhập của {{ $cred['email'] }}. Mật khẩu chỉ hiện một lần, hãy gửi cho người dùng.</p>
        <div class="flex flex-wrap items-center gap-3 text-[13px]">
            <code class="px-2 py-1 rounded bg-surface-2 border border-line" x-ref="txt">Đăng nhập: {{ route('login') }} · Email: {{ $cred['email'] }} · Mật khẩu: {{ $cred['password'] }}</code>
            <button type="button" class="btn btn-sm" @click="navigator.clipboard.writeText($refs.txt.innerText); copied = true; setTimeout(() => copied = false, 1500)">
                <i class="ti" :class="copied ? 'ti-check' : 'ti-copy'"></i><span x-text="copied ? 'Đã chép' : 'Chép'"></span></button>
        </div>
    </div>
@endif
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
                <td class="text-ink-2 num">
                    @if ($u->last_login_at)
                        {{ $u->last_login_at->format('d/m/Y H:i') }}
                    @else
                        <span class="text-ink-3">Chưa đăng nhập</span>
                        @if ($u->credentials_sent_at)<span class="block text-[12px] text-ink-3">Đã gửi email {{ $u->credentials_sent_at->format('d/m H:i') }}</span>@endif
                    @endif
                </td>
                <td class="text-right whitespace-nowrap">
                    @if (! $u->isAdmin() && $u->hasNeverLoggedIn() && (auth()->user()->isAdmin() || ! $u->isStaff()))
                        <form method="POST" action="{{ route('admin.users.credentials', $u) }}" class="inline"
                              onsubmit="return confirm('Gửi lại email đăng nhập cho {{ $u->email }}?\nMột mật khẩu tạm mới sẽ được tạo, mật khẩu cũ không dùng được nữa.')">
                            @csrf
                            <button class="btn btn-ghost btn-sm" title="Gửi lại email thông tin đăng nhập"><i class="ti ti-mail-forward"></i>Gửi lại email</button>
                        </form>
                    @endif
                    <a href="{{ route('admin.users.edit', $u) }}" class="btn btn-ghost btn-sm">Sửa</a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
