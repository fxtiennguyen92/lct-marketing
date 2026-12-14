{{--
    Kết quả kỹ thuật của một lượt kiểm tra, dùng chung cho trang công khai và trang quản trị.
    Biến: $check, $stepLabels, $stepUrl (có __STEP__), $rerunUrl (form tạo lượt mới, có thể null), $aiUrl (có thể null)
--}}
@php
    $groups = [
        'fail' => ['Cần sửa ngay', 'ti-circle-x', 'text-danger'],
        'warn' => ['Nên sửa', 'ti-alert-triangle', 'text-warning'],
        'pass' => ['Đạt', 'ti-circle-check', 'text-success'],
        'info' => ['Thông tin thêm', 'ti-info-circle', 'text-ink-3'],
    ];
    $checks = collect($check->checks())->groupBy('status');
    $counts = $check->counts();
    $modes = \App\Modules\SeoCheck\Support\PageTypeDetector::MODES;
@endphp

@if (! $check->isDone())
    <div class="card mt-6 p-5" x-data="seoCheckRun(@js([
        'steps' => collect($check->steps)->map(fn ($s) => ['key' => $s, 'label' => $stepLabels[$s] ?? $s, 'done' => $check->stepDone($s)])->values(),
        'url' => $stepUrl,
    ]))" x-init="start()">
        <p class="font-medium">Đang kiểm tra ({{ mb_strtolower($modes[$check->mode] ?? $check->mode) }})…</p>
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
    @php
        $verdicts = \App\Modules\SeoCheck\Support\EngineVerdict::evaluate($check->checks());
        $verdictStyle = [
            'ok' => ['ti-circle-check', 'text-success', 'Đủ điều kiện'],
            'risk' => ['ti-alert-triangle', 'text-warning', 'Có nguy cơ'],
            'blocked' => ['ti-circle-x', 'text-danger', 'Bị loại'],
        ];
    @endphp
    <div class="card mt-6">
        <div class="flex flex-wrap items-center gap-x-8 gap-y-4 p-5">
            <div>
                <p class="text-xs text-ink-3">Điểm sẵn sàng kỹ thuật</p>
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
        @if (! empty($check->meta()['score_capped']))
            <p class="border-t border-line px-5 py-3 text-[13px] text-danger">
                Điểm bị giới hạn tối đa {{ config('seocheck.thresholds.knockout_cap') }} vì website đang bị loại khỏi Google hoặc Bing (điểm theo từng tiêu chí là {{ $check->meta()['score_raw'] }}). Sửa các lỗi "Bị loại" bên dưới trước.
            </p>
        @endif
        <div class="border-t border-line px-5 py-4">
            <p class="text-xs text-ink-3">Có đủ điều kiện xuất hiện trong câu trả lời của từng công cụ không</p>
            <ul class="mt-2 divide-y divide-line">
                @foreach ($verdicts as $v)
                    @php([$vIcon, $vColor, $vLabel] = $verdictStyle[$v['status']])
                    <li class="grid gap-x-3 gap-y-0.5 py-2 text-sm sm:grid-cols-[250px_96px_minmax(0,1fr)] sm:items-start">
                        <span class="flex items-center gap-2 font-medium"><i class="ti {{ $vIcon }} {{ $vColor }} text-[18px]"></i>{{ $v['label'] }}</span>
                        <span class="{{ $vColor }} pl-[26px] font-medium sm:pl-0">{{ $vLabel }}</span>
                        <span class="pl-[26px] text-[13px] text-ink-2 sm:pl-0">{{ implode('; ', array_unique($v['reasons'])) }}</span>
                    </li>
                @endforeach
            </ul>
            <p class="mt-2 text-xs text-ink-3">Đủ điều kiện kỹ thuật chưa có nghĩa là sẽ được trích dẫn: điều đó còn phụ thuộc nội dung và độ uy tín của thương hiệu.</p>
        </div>
    </div>

    <div class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-2 text-sm text-ink-2">
        <span>Chế độ: <span class="font-medium text-ink">{{ $modes[$check->mode] ?? $check->mode }}</span></span>
        @if ($rerunUrl)
            <span class="text-ink-3">Kiểm tra lại theo:</span>
            @foreach ($modes as $mode => $label)
                @continue($mode === $check->mode)
                <form method="POST" action="{{ $rerunUrl }}">
                    @csrf
                    <input type="hidden" name="url" value="{{ $check->url }}">
                    <input type="hidden" name="mode" value="{{ $mode }}">
                    <button class="btn btn-sm">{{ $label }}</button>
                </form>
            @endforeach
        @endif
    </div>

    @if ($aiUrl)
        <div class="mt-4 rounded-lg border border-line bg-surface p-4 text-sm text-ink-2">
            <p><span class="font-medium text-ink">Gợi ý sửa nội dung bằng AI:</span> chấm nội dung {{ $check->mode === 'site' ? 'trang chủ' : 'bài viết' }}, chỉ ra đoạn yếu kèm bản viết lại, và kiểm tra website có được Gemini/Google AI trích dẫn không. Dành cho quản trị viên LicorMarketing.</p>
            <a class="mt-2 inline-flex items-center gap-1 font-medium text-accent hover:underline" href="{{ $aiUrl }}">Mở phân tích bằng AI</a>
        </div>
    @endif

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
