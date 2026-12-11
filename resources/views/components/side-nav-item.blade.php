@php($active = ! empty($it['active']))
<a href="{{ $it['href'] }}" title="{{ $it['title'] ?? $it['text'] }}"
   class="nav-link shrink-0 lg:w-full {{ ! empty($sub) ? 'nav-link-sub' : '' }}" :class="collapsed && 'lg:justify-center lg:px-0'"
   @if (! empty($it['keep_range'])) data-keep-range @endif
   @if ($group && ! $active) x-show="!desktop || collapsed || isOpen('{{ $group }}')" @endif
   @if ($active) aria-current="page" @endif>
    <i class="ti {{ $it['icon'] }}"></i>
    <span class="truncate" :class="collapsed && 'lg:hidden'">{{ $it['text'] }}</span>
    @if (! empty($it['badge']))<span class="badge text-[10px] px-1 py-0 shrink-0" :class="collapsed && 'lg:hidden'" title="{{ $it['badge_title'] ?? '' }}">{{ $it['badge'] }}</span>@endif
    @if (! empty($it['count']))
        <span class="ml-auto pl-2 text-[11px] text-ink-3 num shrink-0" :class="collapsed && 'lg:hidden'">{{ number_format($it['count'], 0, ',', '.') }}</span>
    @endif
</a>
