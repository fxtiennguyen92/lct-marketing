@extends('layouts.company', ['title' => $channel ? 'Dashboard '.$channel->label() : 'Dashboard'])
@section('page')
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
        'channel' => $channel?->value,
        'urls' => [
            // Dashboard kênh: gửi kèm ?channel= để thêm widget / lưu bố cục vào đúng dashboard
            'store' => route('widgets.store', array_filter(['channel' => $channel?->value])),
            'layout' => route('widgets.layout', array_filter(['channel' => $channel?->value])),
        ],
    ];
@endphp
<div x-data="dashboard(@js($config))" :class="editing && 'editing'">
    {{-- Tiêu đề + menu Widget --}}
    <div class="flex items-start gap-3 mb-4">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2.5 min-w-0">
                <x-company-logo :company="$company" :size="30" />
                <span class="truncate">{{ $company->name }}</span>
                @if ($channel)
                    <span class="text-ink-3 font-normal shrink-0">/</span>
                    <span class="inline-flex items-center gap-1.5 shrink-0"><i class="ti {{ $channel->icon() }} text-accent"></i>{{ $channel->label() }}</span>
                @endif
            </h1>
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
                    <button type="button" class="menu-item" @click="menu = false; $dispatch('open-annotations')"><i class="ti ti-flag"></i>Ghi chú sự kiện</button>
                    <form method="POST" action="{{ route('widgets.reset', array_filter(['channel' => $channel?->value])) }}" onsubmit="return confirm('Khôi phục bố cục mặc định? Các widget hiện tại sẽ bị thay thế.')">@csrf
                        <button class="menu-item"><i class="ti ti-restore"></i>Khôi phục mặc định</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @include('partials.range-filter')

    {{-- Thanh trạng thái khi đang chỉnh sửa (nhấn giữ một widget hoặc Widget → Chỉnh sửa bố cục) --}}
    <div x-show="editing" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 -translate-y-2" x-transition:enter-end="opacity-100 translate-y-0"
         data-edit-keep class="fixed z-40 top-[4.25rem] right-4 left-4 sm:left-auto sm:w-[360px] card shadow-2xl px-4 py-3 no-print">
        {{-- Góc trên phải, dưới thanh menu: không che các widget cuối trang --}}
        <div class="flex items-start gap-3">
            <i class="ti ti-arrows-move text-accent text-lg shrink-0 mt-0.5"></i>
            <p class="text-[13px] text-ink-2 flex-1 min-w-0">
                <span class="hidden md:inline">Kéo widget để di chuyển, kéo góc dưới phải để đổi kích thước. Bấm <i class="ti ti-check"></i> trên widget, bấm Xong hoặc bấm ra ngoài để lưu.</span><span class="md:hidden">Trên điện thoại chỉ gỡ được widget; sắp xếp trên máy tính. Bấm ra ngoài để xong.</span>
            </p>
        </div>
        <div class="flex justify-end gap-2 mt-2.5">
            <button type="button" class="btn btn-sm" @click="addOpen = true"><i class="ti ti-plus"></i>Thêm widget</button>
            <button type="button" class="btn btn-sm btn-primary" @click="toggleEdit()">Xong</button>
        </div>
    </div>

    <template x-if="!widgets.length">
        <div class="card py-16 flex flex-col items-center text-center gap-3">
            <i class="ti ti-layout-dashboard text-3xl text-ink-3"></i>
            <p class="font-medium">Dashboard đang trống</p>
            <p class="text-[13px] text-ink-2 max-w-sm">{{ $channel ? 'Thêm widget để theo dõi số liệu kênh '.$channel->label().'.' : 'Thêm widget để theo dõi số liệu từ GA4, Search Console, Google Ads, Facebook và Instagram.' }}</p>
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

    @include('dashboard.annotations')

</div>
@endsection
