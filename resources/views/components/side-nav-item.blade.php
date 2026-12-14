@php($active = ! empty($it['active']))
<a href="{{ $it['href'] }}" title="{{ $it['title'] ?? $it['text'] }}"
   class="side-link shrink-0 {{ ! empty($sub) ? 'side-link-sub' : '' }}"
   @if (! empty($it['keep_range'])) data-keep-range @endif
   @if ($group && ! $active) x-show="!desktop || collapsed || isOpen('{{ $group }}')" @endif
   @if ($active) aria-current="page" @endif>
    <i class="ti {{ $it['icon'] }}"></i>
    <span class="side-label truncate">{{ $it['text'] }}</span>
    @if (! empty($it['badge']))<span class="side-extra badge text-[10px] px-1 py-0 shrink-0" title="{{ $it['badge_title'] ?? '' }}">{{ $it['badge'] }}</span>@endif
    @if (! empty($it['count']))
        <span class="side-extra side-count ml-auto pl-2 text-[11px] num shrink-0">{{ number_format($it['count'], 0, ',', '.') }}</span>
    @endif
</a>
