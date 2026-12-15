{{--
    Nhóm lựa chọn nhanh dạng chip.
    Tham số: $name (tên input, không có []), $options (list hoặc [value => label]), $selected (mảng hoặc chuỗi),
             $multiple (mặc định true; false = chọn một, bấm lại để bỏ chọn)
--}}
@php($multiple = $multiple ?? true)
@php($selected = array_map('strval', (array) ($selected ?? [])))
@php($assoc = ! array_is_list($options))
<div class="flex flex-wrap gap-1.5" @if (! $multiple) x-data @endif>
    @foreach ($options as $value => $label)
        @php($value = $assoc ? $value : $label)
        <label class="cursor-pointer">
            <input type="{{ $multiple ? 'checkbox' : 'radio' }}" name="{{ $name }}{{ $multiple ? '[]' : '' }}" value="{{ $value }}" class="peer sr-only"
                   @checked(in_array((string) $value, $selected, true))
                   @if (! $multiple) @click="if ($el.dataset.was === '1') { $el.checked = false; } $root.querySelectorAll('input').forEach(i => i.dataset.was = i.checked ? '1' : '0')" data-was="{{ in_array((string) $value, $selected, true) ? '1' : '0' }}" @endif>
            <span class="inline-flex items-center h-8 px-3 rounded-full border border-line text-[13px] text-ink-2 bg-surface hover:border-line-strong
                         peer-checked:border-accent peer-checked:bg-accent-soft peer-checked:text-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent">{{ $label }}</span>
        </label>
    @endforeach
</div>
