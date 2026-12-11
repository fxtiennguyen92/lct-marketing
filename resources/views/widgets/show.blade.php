@extends('layouts.app', ['title' => $widget['title']])
@section('content')
@php
    $config = [
        'widget' => $widget,
        'range' => [
            'preset' => $preset,
            'compare' => $range->compare,
            'group' => $range->group,
            'from' => $range->fromString(),
            'to' => $range->toString(),
        ],
        'urls' => [
            'detail' => route('widgets.detail', $widget['id']),
            'export' => route('widgets.export', $widget['id']),
            'dashboard' => $dashboardUrl,
        ],
    ];
    $sourceTag = ['ga4' => 'GA4', 'gsc' => 'GSC', 'google_ads' => 'Ads', 'facebook' => 'FB', 'instagram' => 'IG'][$widget['provider']] ?? null;
@endphp
<div x-data="widgetDetail(@js($config))">
    {{-- Tiêu đề --}}
    <a :href="backUrl()" href="{{ $dashboardUrl }}" class="text-[13px] text-ink-2 hover:text-ink inline-flex items-center gap-1 mb-3"><i class="ti ti-arrow-left"></i>{{ $dashboardLabel }}</a>
    <div class="flex flex-wrap items-start gap-3 mb-4">
        <div class="min-w-0">
            <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2.5">
                <x-company-logo :company="$company" :size="26" />
                <span class="truncate">{{ $widget['title'] }}</span>
                @if ($sourceTag)<span class="source-tag">{{ $sourceTag }}</span>@endif
            </h1>
            <p class="text-[13px] text-ink-2 mt-1">{{ $widget['description'] }}</p>
            <p class="text-[13px] text-ink-3 mt-0.5 num">{{ $company->name }} · <span x-text="rangeLabel()"></span></p>
        </div>
        <a :href="exportUrl()" class="btn btn-primary ml-auto shrink-0" x-show="state === 'ok' && tables.length" x-cloak>
            <i class="ti ti-file-spreadsheet"></i>Xuất Excel
        </a>
    </div>

    @include('partials.range-filter')

    {{-- Đang tải --}}
    <div x-show="state === 'loading'" class="space-y-4" aria-busy="true">
        <div class="card p-5"><div class="skeleton h-[320px]"></div></div>
        <div class="card p-5 space-y-3">
            <div class="skeleton h-5 w-1/4"></div>
            <template x-for="i in 6"><div class="skeleton h-8"></div></template>
        </div>
    </div>

    {{-- Nguồn chưa kết nối / lỗi --}}
    <div x-show="state === 'not_connected'" x-cloak class="card py-14 flex flex-col items-center text-center gap-2">
        <i class="ti ti-plug-connected-x text-2xl text-ink-3"></i>
        <p class="font-medium"><span x-text="info?.providerLabel"></span>: <span x-text="info?.status"></span></p>
        <p class="text-[13px] text-ink-2 max-w-md" x-show="info?.message" x-text="info?.message"></p>
        <a x-show="info?.connectUrl" :href="info?.connectUrl" class="btn btn-sm mt-1"><i class="ti ti-plug"></i>Kết nối</a>
    </div>
    <div x-show="state === 'error'" x-cloak class="card py-14 flex flex-col items-center text-center gap-2">
        <p class="text-[13px] text-ink-2">Không tải được dữ liệu.</p>
        <button type="button" class="btn btn-sm" @click="load()">Thử lại</button>
    </div>

    <div x-show="state === 'ok'" x-cloak class="space-y-5">
        {{-- Biểu đồ --}}
        <section class="widget" x-show="hasChart()" :style="{ composite: 'height: 640px', kpis: 'height: auto', empty: 'height: 220px' }[chartKind] ?? 'height: 400px'">
            <div class="widget-body pt-4 flex flex-col" x-ref="chart"></div>
        </section>

        {{-- Bảng dữ liệu --}}
        <template x-for="(t, ti) in tables" :key="ti">
            <section class="card">
                <header class="flex flex-wrap items-center gap-2 px-4 py-3 border-b border-line">
                    <h2 class="font-semibold text-[14px]" x-text="t.title"></h2>
                    <span class="text-xs text-ink-3 num" x-text="pageLabel(t)"></span>

                    <div class="ml-auto flex items-center gap-2">
                        <div class="relative" x-show="hasSearch(t)">
                            <i class="ti ti-search absolute left-2.5 top-1/2 -translate-y-1/2 text-ink-3"></i>
                            <input type="search" class="input h-8 w-48 pl-8 text-[13px]" x-model.debounce.200ms="t.search" @input="t.page = 1" aria-label="Tìm trong bảng" placeholder="Tìm…">
                        </div>
                        <div class="relative" @click.outside="t.colsOpen = false">
                            <button type="button" class="btn btn-sm" @click="t.colsOpen = !t.colsOpen" :aria-expanded="t.colsOpen">
                                <i class="ti ti-columns-3"></i>Cột
                                <span class="text-ink-3 num" x-text="`${visibleColumns(t).length}/${t.columns.length}`"></span>
                            </button>
                            <div x-show="t.colsOpen" x-cloak x-transition.opacity.duration.150ms class="menu right-0 top-9 w-64 max-h-80 overflow-auto">
                                <div class="px-2.5 pt-1.5 pb-1 text-[11px] text-ink-3">Hiện cột</div>
                                <template x-for="c in t.columns" :key="c.key">
                                    <label class="menu-item cursor-pointer">
                                        <input type="checkbox" class="accent-[var(--accent)]" :checked="c.visible" @change="toggleColumn(t, c)">
                                        <span x-text="c.label"></span>
                                    </label>
                                </template>
                                <div class="h-px bg-line my-1"></div>
                                <button type="button" class="menu-item" @click="resetColumns(t)"><i class="ti ti-restore"></i>Mặc định</button>
                            </div>
                        </div>
                    </div>
                </header>

                <div class="overflow-x-auto">
                    <table class="table detail-table">
                        <thead>
                            <tr>
                                <template x-for="c in visibleColumns(t)" :key="c.key">
                                    <th class="group" @click="sortBy(t, c)" :class="c.align === 'right' && 'text-right'"
                                        :aria-sort="t.sortKey === c.key ? (t.sortDir === 'asc' ? 'ascending' : 'descending') : 'none'">
                                        <span class="inline-flex items-center gap-1" :class="c.align === 'right' && 'flex-row-reverse'">
                                            <span x-text="c.label"></span>
                                            <i class="ti text-[13px]" :class="t.sortKey === c.key ? (t.sortDir === 'asc' ? 'ti-arrow-up text-accent' : 'ti-arrow-down text-accent') : 'ti-arrows-sort opacity-0 group-hover:opacity-40'"></i>
                                        </span>
                                    </th>
                                </template>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="(row, ri) in pageRows(t)" :key="ri">
                                <tr>
                                    <template x-for="c in visibleColumns(t)" :key="c.key">
                                        <td :class="[c.align === 'right' ? 'text-right num' : '', tone(row, c), c.wide ? 'min-w-[280px] max-w-[460px]' : 'whitespace-nowrap']">
                                            <template x-if="c.format === 'url' && row[c.key]">
                                                <a :href="row[c.key]" target="_blank" rel="noopener" class="text-accent inline-flex items-center gap-1">Mở <i class="ti ti-external-link"></i></a>
                                            </template>
                                            <template x-if="c.format !== 'url'">
                                                <span :class="c.wide && 'line-clamp-2'" x-text="cell(t, row, c)"></span>
                                            </template>
                                        </td>
                                    </template>
                                </tr>
                            </template>
                            <tr x-show="!filtered(t).length">
                                <td :colspan="visibleColumns(t).length" class="text-center text-ink-3 py-8">Không có dòng nào.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <footer class="flex items-center justify-end gap-2 px-4 py-2.5 border-t border-line" x-show="pages(t) > 1">
                    <button type="button" class="btn btn-sm btn-icon" @click="t.page = Math.max(1, t.page - 1)" :disabled="t.page === 1" aria-label="Trang trước"><i class="ti ti-chevron-left"></i></button>
                    <span class="text-xs text-ink-2 num" x-text="`Trang ${t.page}/${pages(t)}`"></span>
                    <button type="button" class="btn btn-sm btn-icon" @click="t.page = Math.min(pages(t), t.page + 1)" :disabled="t.page === pages(t)" aria-label="Trang sau"><i class="ti ti-chevron-right"></i></button>
                </footer>
            </section>
        </template>
    </div>
</div>
@endsection
