{{-- Ô mật khẩu có nút ẩn/hiện. Nút không nằm trong thứ tự phím Tab để không chen giữa các ô nhập. --}}
<div class="relative" x-data="{ show: false }">
    <input {{ $attributes->merge(['class' => 'input pr-10']) }} :type="show ? 'text' : 'password'" type="password">
    <button type="button" tabindex="-1"
            class="absolute inset-y-0 right-0 w-9 grid place-items-center text-ink-3 hover:text-ink transition-colors"
            @click="show = !show; $nextTick(() => $el.previousElementSibling.focus())"
            :aria-label="show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'" :title="show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'" aria-label="Hiện mật khẩu">
        <i class="ti text-[16px]" :class="show ? 'ti-eye-off' : 'ti-eye'"></i>
    </button>
</div>
