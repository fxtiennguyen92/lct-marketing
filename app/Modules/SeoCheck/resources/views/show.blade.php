@extends('seocheck::layout', ['title' => 'Kết quả check SEO: '.$check->host, 'noindex' => true])

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs text-ink-3">Kết quả kiểm tra</p>
            <h1 class="mt-1 text-[22px] leading-[30px] font-semibold tracking-tight break-all">{{ $check->meta()['title'] ?? $check->host }}</h1>
            <p class="mt-1 text-xs text-ink-3 break-all">
                {{ $check->url }}, lúc {{ $check->created_at->timezone(config('app.timezone'))->format('H:i d/m/Y') }}
                @if (session('reused')) (kết quả đã có trong 24 giờ qua) @endif
            </p>
        </div>
        <a href="{{ route('seocheck.public.home') }}" class="btn"><i class="ti ti-arrow-left"></i> Kiểm tra link khác</a>
    </div>

    @include('seocheck::partials.results')
@endsection
