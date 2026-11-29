<span class="inline-flex items-center gap-2 font-semibold tracking-tight">
    <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true">
        <rect width="24" height="24" rx="6" fill="var(--text)"/>
        <rect x="6" y="12" width="3" height="6" rx="1" fill="var(--accent)"/>
        <rect x="10.5" y="8" width="3" height="10" rx="1" fill="var(--accent)" opacity=".75"/>
        <rect x="15" y="5" width="3" height="13" rx="1" fill="var(--accent)" opacity=".5"/>
    </svg>
    {{-- Màn hình hẹp (compact): hiện tên viết tắt LiMar --}}
    @if ($attributes->get('compact'))
        <span class="text-[15px] sm:hidden">Li<span class="text-ink-2 font-medium">Mar</span></span>
        <span class="text-[15px] hidden sm:inline">Licor<span class="text-ink-2 font-medium">Marketing</span></span>
    @else
        <span class="text-[15px]">Licor<span class="text-ink-2 font-medium">Marketing</span></span>
    @endif
</span>
