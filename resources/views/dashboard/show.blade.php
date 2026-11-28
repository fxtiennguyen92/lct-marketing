@extends('layouts.app', ['title' => 'Dashboard'])
@section('content')
@php
    $presets = ['7d' => '7 ngày', '28d' => '28 ngày', '90d' => '90 ngày', 'this_month' => 'Tháng này', 'last_month' => 'Tháng trước', '12m' => '12 tháng'];
    $config = [
        'widgets' => $widgets,
        'catalog' => $catalog,
        'sources' => $sources,
        'range' => [
            'preset' => request('range', '28d'),
            'compare' => $range->compare,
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
    {{-- Thanh công cụ --}}
    <div class="flex flex-col xl:flex-row xl:items-end gap-4 mb-5">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight truncate">{{ $company->name }}</h1>
            <p class="text-[13px] text-ink-2 mt-0.5">
                <span x-text="range.preset === 'custom' ? range.from.split('-').reverse().join('/') + ' – ' + range.to.split('-').reverse().join('/') : @js($presets)[range.preset] ?? ''"></span>
                <span class="text-ink-3" x-show="range.compare !== 'none'"> · so với <span x-text="range.compare === 'year' ? 'cùng kỳ năm trước' : 'kỳ trước'"></span></span>
            </p>
        </div>

        <div class="xl:ml-auto flex flex-wrap items-center gap-2">
            <div class="segmented overflow-x-auto max-w-full" role="group" aria-label="Khoảng thời gian">
                @foreach ($presets as $key => $label)
                    <button type="button" @click="setPreset('{{ $key }}')" :aria-pressed="range.preset === '{{ $key }}'">{{ $label }}</button>
                @endforeach
                <button type="button" @click="setPreset('custom')" :aria-pressed="range.preset === 'custom'"><i class="ti ti-calendar"></i></button>
            </div>

            <div x-show="range.preset === 'custom'" x-cloak class="flex items-center gap-1.5">
                <input type="date" class="input h-8 w-[140px] text-[13px]" x-model="range.from" aria-label="Từ ngày">
                <span class="text-ink-3">–</span>
                <input type="date" class="input h-8 w-[140px] text-[13px]" x-model="range.to" aria-label="Đến ngày">
                <button type="button" class="btn btn-sm" @click="applyRange()">Áp dụng</button>
            </div>

            <select class="select h-8 w-auto text-[13px]" x-model="range.compare" @change="applyRange()" aria-label="So sánh">
                <option value="previous">So với kỳ trước</option>
                <option value="year">So với năm trước</option>
                <option value="none">Không so sánh</option>
            </select>

            <span class="hidden sm:block h-5 w-px bg-line mx-1"></span>

            <button type="button" class="btn" @click="addOpen = true"><i class="ti ti-plus"></i><span>Thêm widget</span></button>
            <button type="button" class="btn hidden md:inline-flex" :class="editing && 'btn-primary'" @click="toggleEdit()">
                <i class="ti" :class="editing ? 'ti-check' : 'ti-layout-grid'"></i><span x-text="editing ? 'Xong' : 'Sắp xếp'"></span>
            </button>
            <div class="relative" x-data="{ more: false }" @click.outside="more = false">
                <button type="button" class="btn btn-icon" @click="more = !more" aria-label="Thêm tuỳ chọn"><i class="ti ti-dots"></i></button>
                <div x-show="more" x-cloak x-transition.opacity.duration.150ms class="menu right-0 top-10 w-56">
                    <button type="button" class="menu-item" @click="more = false; openExport()"><i class="ti ti-file-type-pdf"></i>Xuất báo cáo PDF</button>
                    <button type="button" class="menu-item" @click="more = false; $dispatch('open-annotations')"><i class="ti ti-flag"></i>Ghi chú sự kiện</button>
                    <form method="POST" action="{{ route('widgets.reset') }}" onsubmit="return confirm('Khôi phục bố cục mặc định? Các widget hiện tại sẽ bị thay thế.')">@csrf
                        <button class="menu-item"><i class="ti ti-restore"></i>Khôi phục bố cục mặc định</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @include('partials.flash')

    <div x-show="editing" x-cloak x-transition.opacity class="mb-3 text-[13px] text-ink-2 flex items-center gap-2">
        <i class="ti ti-info-circle"></i>Kéo biểu tượng <i class="ti ti-grip-vertical"></i> để di chuyển, kéo góc dưới phải để đổi kích thước. Bố cục tự lưu.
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
