@extends('layouts.app', ['title' => 'Check SEO: '.$check->host])
@section('content')
@php
    $ai = $check->results['ai'] ?? [];
    $pages = $check->meta()['pages'] ?? [];
    $content = $ai['content'] ?? [];
    $vis = $ai['visibility'] ?? null;
    $answers = $vis['answers'] ?? [];
@endphp
<div>
    <a href="{{ route('seocheck.staff.index') }}" class="text-[13px] text-ink-2 hover:text-ink"><i class="ti ti-arrow-left"></i> Check SEO</a>
    <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight break-all">{{ $check->meta()['title'] ?? $check->host }}</h1>
            <p class="mt-0.5 text-xs text-ink-3 break-all">{{ $check->url }}, lúc {{ $check->created_at->timezone(config('app.timezone'))->format('H:i d/m/Y') }}</p>
        </div>
        <a href="{{ $publicUrl }}" target="_blank" rel="noopener" class="btn"><i class="ti ti-external-link"></i>Trang kết quả công khai</a>
    </div>

    @include('partials.flash')

    {{-- Màn hình rộng: trái là kết quả kỹ thuật, phải là phần AI. Màn hình hẹp: xếp dọc --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-2 lg:items-start">
        <div class="min-w-0">
            <h2 class="flex items-center gap-2 text-base font-semibold"><i class="ti ti-settings-check text-accent"></i>Kết quả kỹ thuật</h2>
            @include('seocheck::partials.results')
        </div>

        <div class="min-w-0 space-y-6">
            <h2 class="flex items-center gap-2 text-base font-semibold"><i class="ti ti-sparkles text-accent"></i>Phân tích bằng AI</h2>
            @if ($check->isDone())
            <section class="card">
                <header class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-4">
                    <span class="flex size-9 items-center justify-center rounded-md bg-accent-soft"><i class="ti ti-sparkles text-lg text-accent"></i></span>
                    <div class="min-w-0">
                        <h2 class="font-semibold">Gợi ý sửa nội dung bằng AI</h2>
                        <p class="text-xs text-ink-2">Gemini đọc {{ $check->mode === 'site' ? 'trang chủ' : (count($pages) > 1 ? 'từng bài' : 'bài viết') }}, chấm theo hướng dẫn nội dung hữu ích của Google (góc nhìn riêng, thông tin chính xác), chỉ ra đoạn yếu và viết lại sẵn. Điểm này tách riêng, không cộng vào điểm kỹ thuật.</p>
                    </div>
                    <span class="ml-auto text-xs text-ink-3">Chi phí AI hôm nay: {{ number_format($spentToday, 2) }}/{{ number_format($budget, 2) }} USD</span>
                </header>
                <div class="p-5">
                    @if (! $aiReady)
                        <p class="text-[13px] text-ink-2">Chưa có API key Gemini. {{ auth()->user()->isAdmin() ? 'Nhập key ở' : 'Nhờ quản trị viên nhập key ở' }} <a class="text-accent hover:underline" href="{{ auth()->user()->isAdmin() ? route('seocheck.admin.config') : '#' }}">Cấu hình AI</a>.</p>
                    @elseif ($pages === [])
                        <p class="text-[13px] text-ink-2">Không có trang nào đọc được để chấm (trang lỗi hoặc không tìm thấy bài viết).</p>
                    @else
                        @php $pending = collect($pages)->keys()->reject(fn ($i) => isset($content[$i]))->values(); @endphp
                        <div x-data="seoCheckRun(@js([
                            'steps' => collect($pages)->map(fn ($p, $i) => ['key' => (string) $i, 'label' => 'Chấm: '.($p['title'] ?: $p['url']), 'done' => false])->values(),
                            'url' => route('seocheck.staff.content', [$check, '__STEP__']),
                        ]))">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($pending->isNotEmpty())
                                    <button type="button" class="btn btn-primary" @click="steps.forEach(s => s.done = @js($pending->map(fn ($i) => (string) $i)).indexOf(s.key) === -1); start()" :disabled="current !== null">
                                        <i class="ti ti-sparkles"></i>{{ count($content) ? 'Chấm các trang còn lại' : 'Chấm nội dung bằng AI' }}
                                    </button>
                                @endif
                                @if (count($content))
                                    <button type="button" class="btn" @click="steps.forEach(s => s.done = false); start()" :disabled="current !== null"><i class="ti ti-refresh"></i>Chấm lại tất cả</button>
                                @endif
                                <span class="text-xs text-ink-3">Mỗi trang mất khoảng 10–30 giây, chi phí khoảng 0,01–0,05 USD.</span>
                            </div>
                            <ol class="mt-3 space-y-1.5 text-[13px]" x-show="current !== null" x-cloak>
                                <template x-for="step in steps" :key="step.key">
                                    <li class="flex items-center gap-2">
                                        <i class="ti text-[16px]" :class="step.done ? 'ti-circle-check text-success' : (step.key === current ? 'ti-loader-2 animate-spin text-accent' : 'ti-circle text-ink-3')"></i>
                                        <span x-text="step.label"></span>
                                    </li>
                                </template>
                            </ol>
                            <p class="mt-3 text-[13px] text-danger" x-show="error" x-text="error" x-cloak></p>
                        </div>

                    @endif

                    @foreach ($pages as $i => $page)
                        @isset($content[$i])
                            @include('seocheck::staff.ai-content', ['result' => $content[$i], 'many' => count($pages) > 1])
                        @endisset
                    @endforeach
                </div>
            </section>

            <section class="card">
                <header class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-4">
                    <span class="flex size-9 items-center justify-center rounded-md bg-accent-soft"><i class="ti ti-brand-google text-lg text-accent"></i></span>
                    <div class="min-w-0">
                        <h2 class="font-semibold">Độ hiện diện trên Gemini / Google AI</h2>
                        <p class="text-xs text-ink-2">Hỏi Gemini (có tìm kiếm Google) những câu khách hay hỏi, xem {{ $check->host }} có được trích dẫn hoặc nhắc tên không.</p>
                    </div>
                </header>
                <div class="p-5 space-y-4">
                    @if (! $aiReady)
                        <p class="text-[13px] text-ink-2">Chưa có API key Gemini.</p>
                        @if ($vis && count($answers))
                            @include('seocheck::staff.ai-visibility', ['questions' => $vis['questions'], 'answers' => $answers, 'host' => $check->host])
                        @endif
                    @elseif (! $vis || empty($vis['questions']))
                        <form method="POST" action="{{ route('seocheck.staff.questions', $check) }}" x-data="busyForm" @submit="submit($event)">
                            @csrf
                            <button class="btn btn-primary"><i class="ti ti-message-question"></i>Đặt câu hỏi từ nội dung trang chủ</button>
                            <p class="help">Gemini đọc trang chủ, đoán thương hiệu, ngành, khu vực và đặt {{ config('seocheck.gemini.questions') }} câu hỏi như khách hàng thật. Bạn sửa được trước khi chạy.</p>
                        </form>
                    @else
                        <p class="text-[13px] text-ink-2">
                            Thương hiệu: <span class="font-medium text-ink">{{ $vis['brand'] ?? '?' }}</span>@if (! empty($vis['aliases'])) ({{ implode(', ', $vis['aliases']) }})@endif.
                            Ngành: {{ $vis['industry'] ?? '?' }}. Khu vực: {{ $vis['area'] ?? '?' }}.
                        </p>
                        <form method="POST" action="{{ route('seocheck.staff.questions', $check) }}" x-data="{ editing: false }">
                            @csrf
                            <div x-show="editing" x-cloak>
                                <label class="label" for="questions">Câu hỏi (mỗi dòng một câu, tối đa 10)</label>
                                <textarea id="questions" name="questions" rows="6" class="input h-auto py-2 leading-6">{{ implode("\n", $vis['questions']) }}</textarea>
                                <div class="mt-2 flex gap-2"><button class="btn btn-primary btn-sm">Lưu câu hỏi</button><button type="button" class="btn btn-sm" @click="editing = false">Huỷ</button></div>
                            </div>
                            <button type="button" class="btn btn-sm" x-show="!editing" @click="editing = true"><i class="ti ti-pencil"></i>Sửa câu hỏi</button>
                        </form>

                        @php
                            $runs = (int) config('seocheck.gemini.runs');
                            $visSteps = [];
                            foreach ($vis['questions'] as $qi => $q) {
                                $have = \App\Modules\SeoCheck\Support\AiVisibility::normalize($answers[$qi] ?? null)['runs'];
                                for ($r = 0; $r < $runs; $r++) {
                                    $visSteps[] = ['key' => "{$qi}-{$r}", 'label' => 'Câu '.($qi + 1).', lần '.($r + 1).': '.$q, 'done' => false, 'have' => isset($have[$r])];
                                }
                            }
                            $missing = collect($visSteps)->where('have', false)->pluck('key')->values();
                        @endphp
                        <div x-data="seoCheckRun(@js([
                            'steps' => collect($visSteps)->map(fn ($st) => \Illuminate\Support\Arr::except($st, 'have'))->values(),
                            'url' => route('seocheck.staff.visibility', [$check, '__STEP__']),
                        ]))">
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($missing->isNotEmpty())
                                    <button type="button" class="btn btn-primary" @click="steps.forEach(s => s.done = @js($missing).indexOf(s.key) === -1); start()" :disabled="current !== null">
                                        <i class="ti ti-player-play"></i>Hỏi Gemini ({{ $missing->count() }} lượt)
                                    </button>
                                @else
                                    <button type="button" class="btn" @click="steps.forEach(s => s.done = false); start()" :disabled="current !== null"><i class="ti ti-refresh"></i>Hỏi lại tất cả</button>
                                @endif
                                <span class="text-xs text-ink-3">Mỗi câu hỏi {{ $runs }} lần rồi báo theo tỷ lệ, vì câu trả lời của AI thay đổi giữa các lần hỏi. Mỗi lượt là một lần tìm kiếm Google (có phí sau 5.000 lượt miễn phí/tháng).</span>
                            </div>
                            <ol class="mt-3 space-y-1.5 text-[13px]" x-show="current !== null" x-cloak>
                                <template x-for="step in steps" :key="step.key">
                                    <li class="flex items-center gap-2">
                                        <i class="ti text-[16px]" :class="step.done ? 'ti-circle-check text-success' : (step.key === current ? 'ti-loader-2 animate-spin text-accent' : 'ti-circle text-ink-3')"></i>
                                        <span x-text="step.label"></span>
                                    </li>
                                </template>
                            </ol>
                            <p class="mt-3 text-[13px] text-danger" x-show="error" x-text="error" x-cloak></p>
                        </div>

                        @if (count($answers))
                            @include('seocheck::staff.ai-visibility', ['questions' => $vis['questions'], 'answers' => $answers, 'host' => $check->host])
                        @endif
                    @endif
                </div>
            </section>
            @else
                <div class="card p-5 text-[13px] text-ink-2">Phần AI mở sau khi kiểm tra kỹ thuật chạy xong.</div>
            @endif
        </div>
    </div>
</div>
@endsection
