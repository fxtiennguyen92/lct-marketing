@extends('seocheck::layout', ['title' => 'Kết quả check SEO: '.$check->host, 'noindex' => true])

@php
    $groups = [
        'fail' => ['Cần sửa ngay', 'ti-circle-x', 'text-danger'],
        'warn' => ['Nên sửa', 'ti-alert-triangle', 'text-warning'],
        'pass' => ['Đạt', 'ti-circle-check', 'text-success'],
        'info' => ['Thông tin thêm', 'ti-info-circle', 'text-ink-3'],
    ];
    $checks = collect($check->checks())->groupBy('status');
    $counts = $check->counts();
@endphp

@section('content')
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="text-xs text-ink-3">Kết quả kiểm tra</p>
            <h1 class="mt-1 text-[22px] leading-[30px] font-semibold tracking-tight break-all">{{ $check->host }}</h1>
            <p class="mt-1 text-xs text-ink-3">
                {{ $check->url }} · {{ $check->created_at->timezone(config('app.timezone'))->format('H:i d/m/Y') }}
                @if (session('reused')) · kết quả đã có trong 24 giờ qua @endif
            </p>
        </div>
        <a href="{{ route('seocheck.public.home') }}" class="btn"><i class="ti ti-arrow-left"></i> Kiểm tra website khác</a>
    </div>

    @if (! $check->isDone())
        <div class="card mt-6 p-5" x-data="seoCheckRun(@js([
            'steps' => collect($check->steps)->map(fn ($s) => ['key' => $s, 'label' => $stepLabels[$s] ?? $s, 'done' => $check->stepDone($s)])->values(),
            'url' => route('seocheck.public.step', [$check, '__STEP__']),
        ]))" x-init="start()">
            <p class="font-medium">Đang kiểm tra…</p>
            <ol class="mt-3 space-y-2">
                <template x-for="step in steps" :key="step.key">
                    <li class="flex items-center gap-2">
                        <i class="ti text-[18px]" :class="step.done ? 'ti-circle-check text-success' : (step.key === current ? 'ti-loader-2 animate-spin text-accent' : 'ti-circle text-ink-3')"></i>
                        <span :class="step.done ? 'text-ink' : 'text-ink-2'" x-text="step.label"></span>
                    </li>
                </template>
            </ol>
            <p class="mt-4 text-sm text-danger" x-show="error" x-text="error" x-cloak></p>
            <noscript><p class="mt-4 text-sm text-danger">Cần bật JavaScript để chạy kiểm tra.</p></noscript>
        </div>
    @else
        <div class="card mt-6 p-5 flex flex-wrap items-center gap-x-8 gap-y-4">
            <div>
                <p class="text-xs text-ink-3">Điểm sẵn sàng cho AI search</p>
                <p class="mt-1 text-[40px] leading-none font-semibold tracking-tight {{ $check->score === null ? 'text-ink-3' : ($check->score >= 80 ? 'text-success' : ($check->score >= 50 ? 'text-warning' : 'text-danger')) }}">
                    {{ $check->score ?? '–' }}<span class="text-base font-medium text-ink-3">/100</span>
                </p>
            </div>
            <ul class="flex flex-wrap gap-x-6 gap-y-2 text-sm">
                @foreach (['fail', 'warn', 'pass'] as $status)
                    <li class="flex items-center gap-1.5"><i class="ti {{ $groups[$status][1] }} {{ $groups[$status][2] }} text-[18px]"></i>{{ $groups[$status][0] }}: <span class="font-semibold">{{ $counts[$status] ?? 0 }}</span></li>
                @endforeach
            </ul>
        </div>

        @foreach ($groups as $status => [$label, $icon, $color])
            @continue(($checks[$status] ?? collect())->isEmpty())
            <section class="mt-8">
                <h2 class="flex items-center gap-2 font-semibold"><i class="ti {{ $icon }} {{ $color }} text-[18px]"></i>{{ $label }} <span class="text-ink-3 font-normal">({{ count($checks[$status]) }})</span></h2>
                <div class="mt-3 space-y-2">
                    @foreach ($checks[$status] as $item)
                        @include('seocheck::partials.check', ['item' => $item, 'open' => $status === 'fail' || $status === 'warn'])
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif
@endsection
