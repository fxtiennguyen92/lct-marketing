@props([
    // Mục đứng riêng ở đầu menu: [['href', 'icon', 'text', 'active', 'count'?, 'badge'?, 'title'?, 'children'? => [...mục con], 'keep_range'?], ...]
    'top' => [],
    // Nhóm có thể thu gọn: [['key', 'label', 'items' => [...mục như trên]], ...]
    'groups' => [],
    // Khoá lưu trạng thái thu gọn trong trình duyệt (mỗi khu vực một khoá riêng)
    'storageKey' => 'nav',
])
{{--
    Menu trái dùng chung (Dashboard công ty, khu vực vận hành Radar…).
    Màn hình rộng: khối nổi, dính khi cuộn; nút thu gọn thành cột icon; bấm tên nhóm để thu gọn nhóm
    (nhóm đang thu vẫn hiện mục đang xem). Trạng thái nhớ trong trình duyệt.
    Màn hình nhỏ: dải cuộn ngang. Dùng kèm layout lưới: <div x-data="sideNav('khoá')" :class="gridClass"> …
--}}
<aside class="lg:sticky lg:top-20 mb-4 lg:mb-0 min-w-0 lg:p-2 lg:rounded-lg lg:border lg:border-line lg:bg-[var(--lift-surface)] lg:shadow-[var(--lift-1)] lg:max-h-[calc(100vh-6rem)] lg:overflow-y-auto">
    <nav {{ $attributes->merge(['aria-label' => 'Menu']) }}
         class="flex lg:flex-col gap-1 overflow-x-auto lg:overflow-visible pb-2 lg:pb-0 border-b border-line lg:border-0 -mx-1 px-1">
        <div class="hidden lg:flex items-center mb-1" :class="collapsed ? 'justify-center' : 'justify-end'">
            <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="toggle()"
                    :title="collapsed ? 'Mở rộng menu' : 'Thu gọn menu'" :aria-label="collapsed ? 'Mở rộng menu' : 'Thu gọn menu'" :aria-expanded="(!collapsed).toString()">
                <i class="ti" :class="collapsed ? 'ti-layout-sidebar-left-expand' : 'ti-layout-sidebar-left-collapse'"></i>
            </button>
        </div>

        @foreach ($top as $it)
            @include('components.side-nav-item', ['it' => $it, 'group' => null])
            {{-- Menu con (vd. Dashboard theo kênh): thụt vào, có đường dẫn hướng bên trái --}}
            @if (! empty($it['children']))
                <div class="nav-sub flex lg:flex-col gap-1 shrink-0" :class="collapsed && 'is-collapsed'">
                    @foreach ($it['children'] as $child)
                        @include('components.side-nav-item', ['it' => $child, 'group' => null, 'sub' => true])
                    @endforeach
                </div>
            @endif
        @endforeach

        @foreach ($groups as $g)
            <span class="lg:hidden w-px bg-line mx-1 shrink-0"></span>
            <button type="button" x-show="!collapsed" @click="toggleGroup('{{ $g['key'] }}')" :aria-expanded="isOpen('{{ $g['key'] }}').toString()"
                    class="hidden lg:flex w-full items-center gap-1 mt-3 mb-1 px-2.5 py-1 rounded-md text-[11px] font-semibold uppercase tracking-wider text-ink-3 hover:text-ink-2 hover:bg-surface-3 transition-colors">
                @if (! empty($g['icon']))<i class="ti {{ $g['icon'] }} normal-case"></i>@endif
                <span>{{ $g['label'] }}</span>
                @if (! empty($g['badge']))<span class="badge text-[10px] px-1 py-0 normal-case tracking-normal font-medium">{{ $g['badge'] }}</span>@endif
                <i class="ti ti-chevron-down ml-auto transition-transform duration-150" :class="isOpen('{{ $g['key'] }}') ? '' : '-rotate-90'"></i>
            </button>
            <span x-show="collapsed" x-cloak class="hidden lg:block h-px bg-line my-2 mx-2"></span>
            @foreach ($g['items'] as $it)
                @include('components.side-nav-item', ['it' => $it, 'group' => $g['key']])
            @endforeach
        @endforeach
    </nav>
</aside>
