@props(['busyLabel' => 'Đang xử lý…'])
{{-- Nút gửi form dùng cùng x-data="busyForm": đang gửi thì khoá nút và hiện biểu tượng tải --}}
<button {{ $attributes->merge(['class' => 'btn btn-primary']) }} :disabled="busy" :aria-busy="busy">
    <span x-show="!busy" class="inline-flex items-center gap-2">{{ $slot }}</span>
    <span x-show="busy" x-cloak class="inline-flex items-center gap-2">
        <i class="ti ti-loader-2 animate-spin text-[15px]" aria-hidden="true"></i>{{ $busyLabel }}
    </span>
</button>
