@php
    $icon = ['pass' => 'ti-circle-check text-success', 'warn' => 'ti-alert-triangle text-warning', 'fail' => 'ti-circle-x text-danger', 'info' => 'ti-info-circle text-ink-3'];
@endphp
<details class="card group" @if ($open) open @endif>
    <summary class="flex cursor-pointer list-none items-start gap-2 p-4 [&::-webkit-details-marker]:hidden">
        <i class="ti {{ $icon[$item['status']] ?? $icon['info'] }} mt-0.5 text-[18px]"></i>
        <span class="flex-1 font-medium">{{ $item['title'] }}</span>
        <i class="ti ti-chevron-down text-ink-3 transition-transform group-open:rotate-180"></i>
    </summary>
    <div class="space-y-3 px-4 pb-4 pl-10 text-ink-2">
        <p class="break-words">{{ $item['detail'] }}</p>

        @if (! empty($item['items']))
            <ul class="divide-y divide-line rounded-md border border-line text-sm">
                @foreach ($item['items'] as $row)
                    <li class="flex items-center gap-2 px-3 py-2">
                        <i class="ti {{ $icon[$row['status']] ?? $icon['info'] }} text-[16px]"></i>
                        <span class="font-medium text-ink">{{ $row['label'] }}</span>
                        @if (! empty($row['note']))<span class="ml-auto text-right text-xs text-ink-3">{{ $row['note'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if (! empty($item['fix']))
            <p><span class="font-medium text-ink">Cách sửa:</span> {{ $item['fix'] }}</p>
        @endif

        @if (! empty($item['code']))
            <div class="relative" x-data="{ copied: false }">
                <pre class="overflow-x-auto rounded-md border border-line bg-surface-2 p-3 pr-20 text-xs leading-5 text-ink"><code x-ref="code">{{ $item['code'] }}</code></pre>
                <button type="button" class="btn btn-sm absolute right-2 top-2"
                        @click="navigator.clipboard.writeText($refs.code.textContent); copied = true; setTimeout(() => copied = false, 1500)">
                    <i class="ti" :class="copied ? 'ti-check' : 'ti-copy'"></i><span x-text="copied ? 'Đã chép' : 'Chép'">Chép</span>
                </button>
            </div>
        @endif
    </div>
</details>
