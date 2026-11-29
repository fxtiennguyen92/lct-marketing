{{-- Thông báo ngắn (Đã lưu, Đã tạo…): hiện góc trên, tự ẩn sau vài giây. JS gọi bằng window.toast('…'). --}}
<div x-data="toaster(@js(session('status')))" @toast.window="push($event.detail)"
     class="fixed z-[70] top-16 inset-x-4 sm:inset-x-auto sm:right-5 flex flex-col items-center sm:items-end gap-2 pointer-events-none no-print"
     role="status" aria-live="polite">
    <template x-for="t in items" :key="t.id">
        <div x-show="t.show" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             @mouseenter="pause(t)" @mouseleave="resume(t)"
             class="toast-item pointer-events-auto">
            <i class="ti text-base mt-px shrink-0" :class="t.tone === 'error' ? 'ti-alert-circle text-danger' : (t.tone === 'info' ? 'ti-info-circle text-accent' : 'ti-circle-check text-success')"></i>
            <span class="flex-1 min-w-0" x-text="t.message"></span>
            <button type="button" class="text-ink-3 hover:text-ink -mr-1 shrink-0" @click="dismiss(t)" aria-label="Đóng"><i class="ti ti-x"></i></button>
            <span class="toast-progress" :style="`animation-duration:${t.duration}ms; animation-play-state:${t.paused ? 'paused' : 'running'}`"></span>
        </div>
    </template>
</div>
