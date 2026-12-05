@php
    $palettes = [
        'h' => ['Mist blue (mặc định)', ['#4f86c6', '#8fb8de', '#e3a587', '#7fb7a4']],
        'c' => ['Midnight và Cyan', ['#0a1022', '#0891b2', '#e0607e', '#e8a33d']],
        'a' => ['Graphite và Cobalt', ['#09090b', '#2b59c3', '#0e9aa7', '#d4930d']],
        'b' => ['Ink và Vermilion', ['#0b0d12', '#1f2a44', '#e5532d', '#3a7ca5']],
        'd' => ['Tropical', ['#118ab2', '#ef476f', '#06d6a0', '#ffd166']],
        'e' => ['Sorbet', ['#fb8500', '#219ebc', '#90be6d', '#ffb703']],
        'f' => ['Navy heritage', ['#1b2a41', '#b08d57', '#a23e48', '#9da3b4']],
        'g' => ['Vintage earth', ['#3d405b', '#cb997e', '#6b705c', '#a5a58d']],
    ];
    $persist = auth()->check() && ! auth()->user()->isStaff();
@endphp
<div class="relative" x-data="paletteSwitcher(@js(route('preferences.palette')), @js($persist))" @click.outside="open = false">
    <button type="button" class="btn btn-ghost btn-icon" @click="open = !open" aria-label="Đổi bảng màu" title="Bảng màu" :aria-expanded="open">
        <i class="ti ti-palette"></i>
    </button>
    <div x-show="open" x-cloak x-transition.opacity.duration.150ms class="menu right-0 top-10 w-64">
        <div class="px-2.5 pt-1.5 pb-1 text-[11px] text-ink-3">Bảng màu</div>
        @foreach ($palettes as $key => [$name, $swatches])
            <button type="button" class="menu-item" @click="choose('{{ $key }}')" :aria-pressed="current === '{{ $key }}'">
                <span class="flex -space-x-1 shrink-0" aria-hidden="true">
                    @foreach ($swatches as $hex)
                        <span class="w-4 h-4 rounded-full ring-2 ring-[var(--surface)]" style="background: {{ $hex }}"></span>
                    @endforeach
                </span>
                <span class="flex-1">{{ $name }}</span>
                <i class="ti ti-check text-accent" x-show="current === '{{ $key }}'"></i>
            </button>
        @endforeach
        @unless ($persist)
            <p class="px-2.5 pt-1.5 pb-1 text-[11px] text-ink-3 border-t border-line mt-1">Tài khoản quản trị chỉ xem thử, không lưu lựa chọn.</p>
        @endunless
    </div>
</div>
