{{-- Kết quả chấm nội dung một trang. Biến: $result, $many (nhiều trang → hiện tiêu đề trang) --}}
@php
    $avg = count($result['criteria']) ? round(collect($result['criteria'])->avg('score'), 1) : null;
    $tone = fn (int $s) => $s >= 8 ? 'bg-success' : ($s >= 5 ? 'bg-warning' : 'bg-danger');
@endphp
<article class="mt-6 border-t border-line pt-5 first-of-type:border-t-0">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h3 class="font-semibold">
            @if ($many)<a class="hover:underline" href="{{ $result['url'] }}" target="_blank" rel="noopener">{{ $result['title'] ?: $result['url'] }}</a>@else Nhận xét nội dung @endif
        </h3>
        @if ($avg !== null)<span class="text-[13px] text-ink-2">Điểm nội dung (AI) <span class="font-semibold text-ink">{{ str_replace('.', ',', $avg) }}/10</span></span>@endif
    </div>
    @if ($result['summary'])<p class="mt-2 text-ink-2">{{ $result['summary'] }}</p>@endif

    <ul class="mt-4 space-y-3">
        @foreach ($result['criteria'] as $c)
            <li>
                <div class="flex items-center gap-3 text-[13px]">
                    <span class="flex-1 font-medium">{{ $c['name'] }}</span>
                    <span class="w-24 h-1.5 rounded-full bg-surface-3 overflow-hidden" aria-hidden="true"><span class="block h-full {{ $tone($c['score']) }}" style="width: {{ $c['score'] * 10 }}%"></span></span>
                    <span class="w-10 text-right tabular-nums">{{ $c['score'] }}/10</span>
                </div>
                @if ($c['comment'])<p class="mt-0.5 text-[13px] text-ink-2">{{ $c['comment'] }}</p>@endif
            </li>
        @endforeach
    </ul>

    @if (count($result['weak_passages']))
        <h4 class="mt-6 text-[13px] font-semibold">Đoạn nên viết lại</h4>
        <div class="mt-2 space-y-3">
            @foreach ($result['weak_passages'] as $p)
                <div class="rounded-lg border border-line" x-data="{ copied: false }">
                    <blockquote class="border-b border-line bg-surface-2 px-4 py-3 text-[13px] text-ink-2"><span class="text-xs text-ink-3">Hiện tại:</span> “{{ $p['original'] }}”</blockquote>
                    <div class="px-4 py-3 text-[13px] space-y-2">
                        <p><span class="font-medium text-warning">Vấn đề:</span> {{ $p['problem'] }}</p>
                        <div class="flex items-start gap-2">
                            <p class="flex-1 whitespace-pre-line"><span class="font-medium text-success">Viết lại:</span> <span x-ref="text">{{ $p['rewrite'] }}</span></p>
                            <button type="button" class="btn btn-sm shrink-0" @click="navigator.clipboard.writeText($refs.text.textContent); copied = true; setTimeout(() => copied = false, 1500)">
                                <i class="ti" :class="copied ? 'ti-check' : 'ti-copy'"></i><span x-text="copied ? 'Đã chép' : 'Chép'">Chép</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-ink-3">Chỗ ghi [điền: …] là thông tin thật doanh nghiệp cần tự bổ sung. AI không bịa số liệu.</p>
    @endif

    <div class="mt-6 grid gap-6 sm:grid-cols-2">
        @if (count($result['missing_questions']))
            <div>
                <h4 class="text-[13px] font-semibold">Câu khách hay hỏi mà trang chưa trả lời</h4>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-[13px] text-ink-2">
                    @foreach ($result['missing_questions'] as $q)<li>{{ $q }}</li>@endforeach
                </ul>
            </div>
        @endif
        @if (count($result['additions']))
            <div>
                <h4 class="text-[13px] font-semibold">Nên bổ sung</h4>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-[13px] text-ink-2">
                    @foreach ($result['additions'] as $a)<li>{{ $a }}</li>@endforeach
                </ul>
            </div>
        @endif
    </div>

    @if ($result['title_suggestion'] || $result['meta_description_suggestion'])
        <dl class="mt-6 space-y-2 rounded-lg bg-surface-2 p-4 text-[13px]">
            @if ($result['title_suggestion'])<div><dt class="text-xs text-ink-3">Gợi ý title</dt><dd class="font-medium">{{ $result['title_suggestion'] }}</dd></div>@endif
            @if ($result['meta_description_suggestion'])<div><dt class="text-xs text-ink-3">Gợi ý meta description</dt><dd>{{ $result['meta_description_suggestion'] }}</dd></div>@endif
        </dl>
    @endif
</article>
