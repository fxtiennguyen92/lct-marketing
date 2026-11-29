@extends('layouts.app', ['title' => 'Dashboard'])
@section('content')
@php
    $presets = \App\Support\DateRange::PRESETS;
    $groups = \App\Support\DateRange::GROUPS;
    $preset = request('range', '1m');
    if ($preset !== 'custom' && ! isset($presets[$preset])) {
        $preset = '1m';
    }
    $config = [
        'widgets' => $widgets,
        'catalog' => $catalog,
        'sources' => $sources,
        'range' => [
            'preset' => $preset,
            'compare' => $range->compare,
            'group' => $range->group,
            'from' => $range->fromString(),
            'to' => $range->toString(),
        ],
        'urls' => [
            'store' => route('widgets.store'),
            'layout' => route('widgets.layout'),
            'report' => route('report'),
        ],
    ];
@endphp
<div x-data="dashboard(@js($config))" :class="editing && 'editing'">
    {{-- Tiêu đề + menu Widget --}}
    <div class="flex items-start gap-3 mb-4">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight truncate">{{ $company->name }}</h1>
            <p class="text-[13px] text-ink-2 mt-0.5 num">
                <span x-text="rangeLabel()"></span>
                <span class="text-ink-3" x-show="range.compare !== 'none'"> · so với <span x-text="range.compare === 'year' ? 'cùng kỳ năm trước' : 'kỳ trước'"></span></span>
            </p>
        </div>

        <div class="ml-auto shrink-0 flex items-center gap-2">
            <button type="button" class="btn btn-primary" x-show="editing" x-cloak data-edit-keep @click="toggleEdit()"><i class="ti ti-check"></i>Xong</button>
            <div class="relative" x-show="!editing" x-data="{ menu: false }" @click.outside="menu = false">
                <button type="button" class="btn" @click="menu = !menu" :aria-expanded="menu" aria-haspopup="true">
                    <i class="ti ti-layout-dashboard"></i>Widget<i class="ti ti-chevron-down text-ink-3 -mr-1"></i>
                </button>
                <div x-show="menu" x-cloak x-transition.opacity.duration.150ms class="menu right-0 top-10 w-60">
                    <button type="button" class="menu-item" @click="menu = false; addOpen = true"><i class="ti ti-plus"></i>Thêm widget</button>
                    <button type="button" class="menu-item" @click="menu = false; toggleEdit()"><i class="ti ti-layout-grid"></i>Chỉnh sửa bố cục</button>
                    <div class="h-px bg-line my-1"></div>
                    <button type="button" class="menu-item" @click="menu = false; openExport()"><i class="ti ti-file-type-pdf"></i>Xuất báo cáo PDF</button>
                    <button type="button" class="menu-item" @click="menu = false; $dispatch('open-annotations')"><i class="ti ti-flag"></i>Ghi chú sự kiện</button>
                    <form method="POST" action="{{ route('widgets.reset') }}" onsubmit="return confirm('Khôi phục bố cục mặc định? Các widget hiện tại sẽ bị thay thế.')">@csrf
                        <button class="menu-item"><i class="ti ti-restore"></i>Khôi phục bố cục mặc định</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Bộ lọc: một hàng, cuộn ngang trên màn hình hẹp, tuỳ chọn ngày mở dạng popover --}}
    <div class="flex items-center gap-2 mb-5 -mx-4 px-4 lg:mx-0 lg:px-0 overflow-x-auto lg:overflow-visible" style="scrollbar-width: none">
        <div class="segmented shrink-0" role="group" aria-label="Khoảng thời gian">
            @foreach ($presets as $key => $label)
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
            @foreach ($groups as $key => $label)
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

    {{-- Thanh trạng thái khi đang chỉnh sửa (nhấn giữ một widget hoặc Widget → Chỉnh sửa bố cục) --}}
    <div x-show="editing" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-4" x-transition:enter-end="opacity-100 translate-y-0"
         data-edit-keep class="fixed z-40 bottom-4 left-1/2 -translate-x-1/2 w-[calc(100%-2rem)] max-w-xl card shadow-2xl px-4 py-3 flex items-center gap-3 no-print">
        <i class="ti ti-arrows-move text-accent text-lg shrink-0"></i>
        <p class="text-[13px] text-ink-2 flex-1 min-w-0">
            <span class="hidden md:inline">Kéo widget để di chuyển, kéo góc dưới phải để đổi kích thước. Bấm <i class="ti ti-check"></i> trên widget, bấm Xong hoặc bấm ra ngoài để lưu.</span><span class="md:hidden">Trên điện thoại chỉ gỡ được widget; sắp xếp trên máy tính. Bấm ra ngoài để xong.</span>
        </p>
        <button type="button" class="btn btn-sm shrink-0" @click="addOpen = true"><i class="ti ti-plus"></i><span class="hidden sm:inline">Thêm</span></button>
        <button type="button" class="btn btn-sm btn-primary shrink-0" @click="toggleEdit()">Xong</button>
    </div>

    <template x-if="!widgets.length">
        <div class="card py-16 flex flex-col items-center text-center gap-3">
            <i class="ti ti-layout-dashboard text-3xl text-ink-3"></i>
            <p class="font-medium">Dashboard đang trống</p>
            <p class="text-[13px] text-ink-2 max-w-sm">Thêm widget để theo dõi số liệu từ GA4, Search Console, Facebook và Instagram.</p>
            <button type="button" class="btn btn-primary mt-1" @click="addOpen = true"><i class="ti ti-plus"></i>Thêm widget</button>
        </div>
    </template>

    <div class="grid-stack" x-ref="grid"></div>

    {{-- Hộp thoại thêm widget --}}
    <div x-show="addOpen" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center p-0 sm:p-6" @keydown.escape.window="addOpen = false" role="dialog" aria-modal="true" aria-labelledby="add-title">
        <div class="absolute inset-0 bg-black/40" @click="addOpen = false" x-show="addOpen" x-transition.opacity></div>
        <div class="relative card w-full sm:max-w-2xl max-h-[85vh] flex flex-col rounded-b-none sm:rounded-lg shadow-2xl"
             x-show="addOpen" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-3" x-transition:enter-end="opacity-100 translate-y-0">
            <div class="flex items-center px-5 h-14 border-b border-line shrink-0">
                <h2 id="add-title" class="font-semibold">Thêm widget</h2>
                <button type="button" class="btn btn-ghost btn-icon ml-auto" @click="addOpen = false" aria-label="Đóng"><i class="ti ti-x"></i></button>
            </div>
            <div class="overflow-auto p-5 space-y-6">
                <template x-for="(items, group) in catalog" :key="group">
                    <section>
                        <h3 class="text-xs font-medium text-ink-3 mb-2" x-text="group"></h3>
                        <div class="grid sm:grid-cols-2 gap-2">
                            <template x-for="item in items" :key="item.type">
                                <button type="button" @click="add(item.type)" class="text-left card p-3 hover:border-accent hover:bg-surface-2 transition-colors">
                                    <div class="flex items-center gap-2">
                                        <span class="text-[13px] font-medium" x-text="item.title"></span>
                                        <span class="badge" x-show="isAdded(item.type)">Đã có</span>
                                        <span class="badge badge-warning ml-auto" x-show="!sourceReady(item.provider)">Chưa kết nối</span>
                                    </div>
                                    <p class="text-xs text-ink-2 mt-1" x-text="item.description"></p>
                                </button>
                            </template>
                        </div>
                    </section>
                </template>
            </div>
        </div>
    </div>

    {{-- Hộp thoại xuất PDF --}}
    <div x-show="exportOpen" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-6" @keydown.escape.window="exportOpen = false" role="dialog" aria-modal="true" aria-labelledby="export-title">
        <div class="absolute inset-0 bg-black/40" @click="exportOpen = false" x-show="exportOpen" x-transition.opacity></div>
        <div class="relative card w-full sm:max-w-md max-h-[85vh] flex flex-col rounded-b-none sm:rounded-lg shadow-2xl" x-show="exportOpen" x-transition>
            <div class="flex items-center px-5 h-14 border-b border-line shrink-0">
                <h2 id="export-title" class="font-semibold">Xuất báo cáo PDF</h2>
                <button type="button" class="btn btn-ghost btn-icon ml-auto" @click="exportOpen = false" aria-label="Đóng"><i class="ti ti-x"></i></button>
            </div>
            <div class="overflow-auto p-5">
                <p class="text-[13px] text-ink-2 mb-3">Chọn widget cần đưa vào báo cáo. Trình duyệt sẽ mở bản in, chọn "Lưu thành PDF".</p>
                <div class="flex gap-3 mb-2 text-xs">
                    <button type="button" class="text-accent" @click="exportSelection = widgets.map(w => w.id)">Chọn tất cả</button>
                    <button type="button" class="text-ink-2" @click="exportSelection = []">Bỏ chọn</button>
                </div>
                <ul class="space-y-1">
                    <template x-for="w in widgets" :key="w.id">
                        <li><label class="flex items-center gap-2.5 py-1.5 text-[13px] cursor-pointer">
                            <input type="checkbox" :value="w.id" x-model.number="exportSelection" class="accent-[var(--accent)]">
                            <span x-text="w.title"></span>
                        </label></li>
                    </template>
                </ul>
            </div>
            <div class="px-5 py-3 border-t border-line flex justify-end gap-2">
                <button type="button" class="btn" @click="exportOpen = false">Huỷ</button>
                <button type="button" class="btn btn-primary" @click="exportPdf()"><i class="ti ti-file-type-pdf"></i>Mở bản in</button>
            </div>
        </div>
    </div>

    @include('dashboard.annotations')

    <div x-show="toast" x-cloak x-transition.opacity class="toast" role="status" x-text="toast"></div>
</div>
@endsection
