{{-- Kết quả hỏi Gemini, mỗi câu hỏi nhiều lần. Biến: $questions, $answers (theo chỉ số câu hỏi), $host --}}
@php
    use App\Modules\SeoCheck\Support\AiVisibility;
    $summaries = collect($questions)->map(fn ($q, $i) => AiVisibility::summarize($answers[$i] ?? null));
    $totalRuns = $summaries->sum('runs');
    $totalCited = $summaries->sum('cited');
    $totalMentioned = $summaries->sum('mentioned');
    $pct = fn (int $part, int $all) => $all ? round($part / $all * 100) : 0;
    $bareHost = preg_replace('~^www\.~', '', $host);
@endphp
<div class="rounded-lg bg-surface-2 p-4 text-[13px]">
    Qua {{ $totalRuns }} lượt hỏi, <span class="font-medium text-ink">{{ $host }}</span> được trích dẫn
    <span class="font-semibold">{{ $pct($totalCited, $totalRuns) }}%</span> số lần,
    được nhắc tới (trích dẫn hoặc nêu tên) <span class="font-semibold">{{ $pct($totalMentioned, $totalRuns) }}%</span> số lần.
    <span class="block mt-1 text-xs text-ink-3">Đây là ước lượng cho Google AI (AI Overviews, AI Mode), không phải ChatGPT. Tỷ lệ đáng tin hơn khi theo dõi định kỳ.</span>
</div>

<ul class="divide-y divide-line rounded-lg border border-line">
    @foreach ($questions as $i => $question)
        @php($sum = $summaries[$i])
        <li class="p-4" x-data="{ open: false }">
            <div class="flex items-start gap-2">
                <i class="ti mt-0.5 text-[18px] {{ ! $sum['runs'] ? 'ti-circle text-ink-3' : ($sum['cited'] ? 'ti-circle-check text-success' : ($sum['mentioned'] ? 'ti-alert-triangle text-warning' : 'ti-circle-x text-danger')) }}"></i>
                <div class="min-w-0 flex-1">
                    <p class="font-medium">{{ $question }}</p>
                    @if ($sum['runs'])
                        <p class="mt-0.5 text-[13px] text-ink-2">
                            Được trích dẫn {{ $sum['cited'] }}/{{ $sum['runs'] }} lần, được nhắc tới {{ $sum['mentioned'] }}/{{ $sum['runs'] }} lần.
                        </p>
                        @if (count($sum['sources']))
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach (array_slice($sum['sources'], 0, 10, true) as $domain => $times)
                                    <span class="badge {{ str_contains($domain, $bareHost) ? 'badge-success' : '' }}" title="Xuất hiện {{ $times }}/{{ $sum['runs'] }} lần">{{ $domain }}@if ($sum['runs'] > 1) ×{{ $times }}@endif</span>
                                @endforeach
                            </div>
                        @endif
                        @if ($sum['answer'])
                            <button type="button" class="mt-2 text-xs text-accent hover:underline" @click="open = !open" x-text="open ? 'Ẩn câu trả lời' : 'Xem câu trả lời gần nhất của Gemini'"></button>
                            <p x-show="open" x-cloak class="mt-2 whitespace-pre-line rounded-md bg-surface-2 p-3 text-[13px] text-ink-2">{{ $sum['answer'] }}</p>
                        @endif
                    @else
                        <p class="mt-0.5 text-[13px] text-ink-3">Chưa hỏi.</p>
                    @endif
                </div>
            </div>
        </li>
    @endforeach
</ul>
<p class="text-xs text-ink-3">Các website hay được trích dẫn là đối thủ thật sự trên AI search: xem họ viết gì, có mặt ở đâu (báo, diễn đàn, trang review) để học theo.</p>
