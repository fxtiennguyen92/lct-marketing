@extends('layouts.app', ['title' => 'Công ty'])
@section('content')
<div class="flex items-center gap-3 mb-5">
    <div>
        <h1 class="text-xl font-semibold tracking-tight">Công ty</h1>
        <p class="text-[13px] text-ink-2 mt-0.5">Mỗi công ty có một dashboard và bộ nguồn dữ liệu riêng.</p>
    </div>
    <a href="{{ route('admin.companies.create') }}" class="btn btn-primary ml-auto"><i class="ti ti-plus"></i>Thêm công ty</a>
</div>
@include('partials.flash')
<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr><th>Tên</th><th>Website</th><th>Nguồn dữ liệu</th><th class="text-right">Người dùng</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
        @forelse ($companies as $c)
            <tr>
                <td class="font-medium"><span class="inline-flex items-center gap-2.5"><x-company-logo :company="$c" :size="24" />{{ $c->name }}</span></td>
                <td class="text-ink-2 max-w-[220px] truncate">{{ $c->website ?: '—' }}</td>
                <td>
                    <div class="flex gap-1">
                    @foreach ($c->dataSources as $s)
                        <span class="badge badge-{{ $s->status->tone() }}" title="{{ $s->provider->label() }}: {{ $s->status->label() }}">{{ $s->provider->shortLabel() }}</span>
                    @endforeach
                    @if ($c->dataSources->isEmpty())<span class="text-ink-3">—</span>@endif
                    </div>
                </td>
                <td class="text-right num">{{ $c->users_count }}</td>
                <td>@if ($c->is_active)<span class="badge badge-success">Hoạt động</span>@else<span class="badge">Tạm dừng</span>@endif</td>
                <td class="text-right whitespace-nowrap">
                    <form method="POST" action="{{ route('companies.switch', $c) }}" class="inline">@csrf
                        <button class="btn btn-ghost btn-sm">Mở dashboard</button>
                    </form>
                    <a href="{{ route('admin.companies.edit', $c) }}" class="btn btn-ghost btn-sm">Sửa</a>
                </td>
            </tr>
        @empty
            <tr><td colspan="6" class="text-center text-ink-2 py-10">Chưa có công ty nào.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
