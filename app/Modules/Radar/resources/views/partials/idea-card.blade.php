<article class="card p-4 flex flex-col gap-2 {{ $idea->status === 'skipped' ? 'opacity-60' : '' }}" x-data="{ open: false }">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <h3 class="font-semibold leading-snug">{{ $idea->title }}</h3>
            <div class="text-xs text-ink-3 mt-0.5 flex flex-wrap gap-x-2">
                @if ($showCompany ?? false)<span>{{ $idea->company?->name }}</span>@endif
                @if ($idea->channel)<span>{{ $idea->channel }}</span>@endif
                @if ($idea->format)<span>{{ $idea->format }}</span>@endif
                @if ($idea->trend)<span>trend: {{ $idea->trend->label }}</span>@endif
                @if ($idea->origin === 'web')<span class="text-accent">viết lại trên web</span>@endif
            </div>
        </div>
        <div class="ml-auto shrink-0 text-right">
            @if ($idea->post_before)<span class="badge {{ $idea->post_before->isPast() ? 'badge-danger' : 'badge-warning' }}">Đăng trước {{ $idea->post_before->format('d/m') }}</span>@endif
            @if ($idea->status === 'used')<span class="badge badge-success">Đã dùng</span>@endif
        </div>
    </div>
    @if ($idea->hook)<p class="text-[13px]"><span class="text-ink-3">Mở đầu:</span> {{ $idea->hook }}</p>@endif
    <button type="button" class="text-[13px] text-accent text-left hover:underline" @click="open = !open" x-text="open ? 'Thu gọn' : 'Xem kịch bản và caption'"></button>
    <div x-show="open" x-cloak class="space-y-2 text-[13px]">
        @if ($idea->script)<div><div class="text-ink-3 text-xs mb-0.5">Kịch bản</div><p class="whitespace-pre-line">{{ $idea->script }}</p></div>@endif
        @if ($idea->caption)<div><div class="text-ink-3 text-xs mb-0.5">Caption</div><p class="whitespace-pre-line">{{ $idea->caption }}</p></div>@endif
        @if ($idea->hashtags)<p class="text-accent">{{ collect($idea->hashtags)->map(fn ($h) => '#'.ltrim($h, '#'))->implode(' ') }}</p>@endif
    </div>
    @if ($actions ?? false)
        <div class="flex flex-wrap gap-1.5 pt-1 border-t border-line mt-1">
            @foreach (['used' => ['ti-check', 'Đã dùng'], 'skipped' => ['ti-x', 'Bỏ qua'], 'draft' => ['ti-arrow-back-up', 'Đưa về nháp']] as $st => [$icon, $label])
                @if ($idea->status !== $st)
                    <form method="POST" action="{{ route('radar.company.ideas.status', $idea) }}">@csrf<input type="hidden" name="status" value="{{ $st }}"><button class="btn btn-ghost btn-sm"><i class="ti {{ $icon }}"></i>{{ $label }}</button></form>
                @endif
            @endforeach
            @if ($canRewrite ?? false)
                <form method="POST" action="{{ route('radar.company.ideas.rewrite', $idea) }}" class="flex gap-1.5 ml-auto" x-data="busyForm" @submit="submit">
                    @csrf
                    <input class="input h-7 text-xs w-44" name="instruction" placeholder="Yêu cầu (tuỳ chọn)">
                    <button class="btn btn-sm" :disabled="busy"><i class="ti" :class="busy ? 'ti-loader-2 animate-spin' : 'ti-wand'"></i>Viết lại</button>
                </form>
            @endif
        </div>
    @endif
</article>
