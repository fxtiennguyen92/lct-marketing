@extends('layouts.guest', ['title' => 'Chọn công ty'])
@section('content')
    <h1 class="text-xl font-semibold tracking-tight">Chọn công ty</h1>
    <p class="text-ink-2 mt-1 mb-5">Mỗi dashboard dành cho một công ty. Bạn có thể đổi công ty bất cứ lúc nào ở thanh trên cùng.</p>
    <ul class="space-y-2">
        @foreach ($companies as $i => $c)
            <li class="reveal" style="animation-delay: {{ $i * 40 }}ms">
                <form method="POST" action="{{ route('companies.switch', $c) }}">@csrf
                    <button class="w-full card px-4 py-3 flex items-center gap-3 text-left hover:border-line-strong hover:bg-surface-2 transition-colors">
                        <span class="w-9 h-9 rounded-md bg-surface-3 flex items-center justify-center text-ink-2"><i class="ti ti-building text-lg"></i></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium truncate">{{ $c->name }}</span>
                            <span class="block text-xs text-ink-3 truncate">{{ $c->website ?: 'Chưa có website' }} · {{ $c->data_sources_count }} nguồn dữ liệu</span>
                        </span>
                        <i class="ti ti-arrow-right text-ink-3"></i>
                    </button>
                </form>
            </li>
        @endforeach
    </ul>
    <form method="POST" action="{{ route('logout') }}" class="mt-6 text-center">@csrf
        <button class="text-[13px] text-ink-2 hover:text-accent">Đăng xuất</button>
    </form>
@endsection
