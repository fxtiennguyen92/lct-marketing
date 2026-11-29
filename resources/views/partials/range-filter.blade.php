{{-- Bộ lọc thời gian dùng chung (dashboard, trang chi tiết widget). Cần Alpine component có rangeControls(). --}}
    <div class="flex items-center gap-2 mb-5 -mx-4 px-4 lg:mx-0 lg:px-0 overflow-x-auto lg:overflow-visible" style="scrollbar-width: none">
        <div class="segmented shrink-0" role="group" aria-label="Khoảng thời gian">
            @foreach (\App\Support\DateRange::PRESETS as $key => $label)
                <button type="button" @click="setPreset('{{ $key }}')" :aria-pressed="range.preset === '{{ $key }}'">{{ $label }}</button>
            @endforeach
        </div>

        <div class="shrink-0" @click.outside="customOpen = false" @keydown.escape.window="customOpen = false">
            <button type="button" x-ref="customBtn" class="btn h-8 text-[13px]" :class="range.preset === 'custom' && 'border-accent text-accent'"
                    @click="toggleCustom()" :aria-expanded="customOpen" aria-haspopup="dialog">
                <i class="ti ti-calendar"></i><span x-text="range.preset === 'custom' ? customLabel() : 'Tuỳ chọn'"></span>
            </button>
            <div x-show="customOpen" x-cloak x-transition.opacity.duration.150ms class="menu p-3 w-[290px]" :style="popoverStyle" role="dialog" aria-label="Chọn khoảng thời gian">
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="label" for="range-from">Từ ngày</label>
                        <input id="range-from" type="date" class="input h-9 text-[13px]" x-model="draft.from" :max="draft.to" @input="customError = ''">
                    </div>
                    <div>
                        <label class="label" for="range-to">Đến ngày</label>
                        <input id="range-to" type="date" class="input h-9 text-[13px]" x-model="draft.to" :min="draft.from" @input="customError = ''">
                    </div>
                </div>
                <p class="text-xs text-danger mt-2" x-show="customError" x-text="customError"></p>
                <div class="flex justify-end gap-2 mt-3">
                    <button type="button" class="btn btn-sm btn-ghost" @click="customOpen = false">Huỷ</button>
                    <button type="button" class="btn btn-sm btn-primary" @click="applyCustom()">Áp dụng</button>
                </div>
            </div>
        </div>

        <span class="h-5 w-px bg-line shrink-0 mx-1"></span>

        <div class="segmented shrink-0" role="group" aria-label="Hiển thị theo">
            @foreach (\App\Support\DateRange::GROUPS as $key => $label)
                <button type="button" @click="setGroup('{{ $key }}')" :aria-pressed="range.group === '{{ $key }}'">{{ $label }}</button>
            @endforeach
        </div>

        <select class="select h-8 w-auto shrink-0 text-[13px]" x-model="range.compare" @change="applyRange()" aria-label="So sánh">
            <option value="previous">So với kỳ trước</option>
            <option value="year">So với năm trước</option>
            <option value="none">Không so sánh</option>
        </select>
    </div>

    @include('partials.flash')

