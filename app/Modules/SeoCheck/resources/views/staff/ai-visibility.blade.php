{{-- Kết quả hỏi Gemini. Biến: $questions, $answers (theo chỉ số câu hỏi), $host --}}
@php
    $done = collect($answers);
    $cited = $done->where('cited', true)->count();
    $mentioned = $done->filter(fn ($a) => $a['cited'] || $a['mentioned'])->count();
@endphp
<div class="rounded-lg bg-surface-2 p-4 text-[13px]">
    <span class="font-medium text-ink">{{ $host }}</span> được trích dẫn trong <span class="font-semibold">{{ $cited }}/{{ $done->count() }}</span> câu trả lời,
    được nhắc tới (trích dẫn hoặc nêu tên) trong <span class="font-semibold">{{ $mentioned }}/{{ $done->count() }}</span>.
    <span class="block mt-1 text-xs text-ink-3">Đây là ước lượng cho Google AI (AI Overviews, AI Mode), không phải ChatGPT. Mỗi lần hỏi có thể ra kết quả khác.</span>
</div>

<ul class="divide-y divide-line rounded-lg border border-line">
    @foreach ($questions as $i => $question)
        @php($a = $answers[$i] ?? null)
        <li class="p-4" x-data="{ open: false }">
            <div class="flex items-start gap-2">
                <i class="ti mt-0.5 text-[18px] {{ ! $a ? 'ti-circle text-ink-3' : ($a['cited'] ? 'ti-circle-check text-success' : ($a['mentioned'] ? 'ti-alert-triangle text-warning' : 'ti-circle-x text-danger')) }}"></i>
                <div class="min-w-0 flex-1">
                    <p class="font-medium">{{ $question }}</p>
                    @if ($a)
                        <p class="mt-0.5 text-[13px] text-ink-2">
                            {{ $a['cited'] ? 'Được trích dẫn làm nguồn.' : ($a['mentioned'] ? 'Được nhắc tên nhưng không được trích dẫn làm nguồn.' : 'Không được nhắc tới.') }}
                        </p>
                        @if (count($a['sources']))
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ($a['sources'] as $domain)
                                    <span class="badge {{ str_contains($domain, preg_replace('~^www\.~', '', $host)) ? 'badge-success' : '' }}">{{ $domain }}</span>
                                @endforeach
                            </div>
                        @endif
                        <button type="button" class="mt-2 text-xs text-accent hover:underline" @click="open = !open" x-text="open ? 'Ẩn câu trả lời' : 'Xem câu trả lời của Gemini'"></button>
                        <p x-show="open" x-cloak class="mt-2 whitespace-pre-line rounded-md bg-surface-2 p-3 text-[13px] text-ink-2">{{ $a['answer'] }}</p>
                    @else
                        <p class="mt-0.5 text-[13px] text-ink-3">Chưa hỏi.</p>
                    @endif
                </div>
            </div>
        </li>
    @endforeach
</ul>
<p class="text-xs text-ink-3">Các website hay được trích dẫn là đối thủ thật sự trên AI search: xem họ viết gì, có mặt ở đâu (báo, diễn đàn, trang review) để học theo.</p>
