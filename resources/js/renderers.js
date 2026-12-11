import * as echarts from 'echarts/core';
import { BarChart, HeatmapChart, LineChart } from 'echarts/charts';
import { GridComponent, LegendComponent, MarkLineComponent, TooltipComponent, VisualMapComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { countUp, esc, fmt, fmtAxis, fmtDelta, periodLabel, shortDate } from './format';
import { palette } from './theme';

echarts.use([LineChart, BarChart, HeatmapChart, GridComponent, TooltipComponent, LegendComponent, MarkLineComponent, VisualMapComponent, CanvasRenderer]);

const SOURCE_LABEL = { ga4: 'GA4', gsc: 'GSC', google_ads: 'Ads', facebook: 'FB', instagram: 'IG' };

/**
 * Vẽ dữ liệu widget vào container. Trả về danh sách chart ECharts để resize/xuất ảnh.
 */
export function renderWidget(container, data) {
    container.innerHTML = '';
    const charts = [];

    if (!data || data.kind === 'empty') {
        container.innerHTML = emptyState(data?.message);
        return charts;
    }

    const parts = data.kind === 'composite' ? data.parts : [data];
    const composite = data.kind === 'composite';
    container.classList.toggle('flex', true);
    container.classList.toggle('flex-col', true);
    container.classList.toggle('gap-3', composite);

    // Dựng toàn bộ khung (kể cả ghi chú) trước, rồi mới vẽ, để biểu đồ đo đúng chiều cao còn lại
    const slots = parts.map((part) => {
        const el = document.createElement('div');
        const grows = ['line', 'bar', 'heatmap', 'table', 'posts', 'list'].includes(part.kind);
        el.className = grows ? 'flex-1 min-h-0 flex flex-col' : 'shrink-0';
        container.appendChild(el);
        return [el, part];
    });

    if (data.note) {
        const n = document.createElement('p');
        n.className = 'shrink-0 mt-2 text-[11px] leading-4 text-ink-3';
        n.textContent = data.note;
        container.appendChild(n);
    }

    for (const [el, part] of slots) {
        const r = RENDERERS[part.kind];
        if (r) charts.push(...(r(el, part) || []));
    }

    // Biểu đồ tự co giãn theo khung (khi kéo đổi kích thước, khi lưới sắp xếp lại, khi xoay màn hình)
    charts.forEach(autoResize);

    return charts;
}

function autoResize(chart) {
    const dom = chart.getDom();
    let last = `${dom.clientWidth}x${dom.clientHeight}`;
    let frame;
    const ro = new ResizeObserver(() => {
        const size = `${dom.clientWidth}x${dom.clientHeight}`;
        if (size === last || chart.isDisposed()) return;
        last = size;
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => !chart.isDisposed() && chart.resize());
    });
    ro.observe(dom);
    // Ngắt theo dõi khi biểu đồ bị huỷ
    const dispose = chart.dispose.bind(chart);
    chart.dispose = () => {
        ro.disconnect();
        dispose();
    };
}

const RENDERERS = {
    kpis: renderKpis,
    line: renderLine,
    bar: renderBar,
    heatmap: renderHeatmap,
    table: renderTable,
    posts: renderPosts,
    list: renderList,
};

function emptyState(message) {
    return `<div class="h-full flex flex-col items-center justify-center text-center gap-2 py-6">
        <i class="ti ti-chart-dots-3 text-2xl text-ink-3" aria-hidden="true"></i>
        <p class="text-[13px] text-ink-2 max-w-[280px]">${esc(message || 'Chưa có dữ liệu.')}</p>
    </div>`;
}

function deltaHtml(delta, unit, invert) {
    if (delta === null || delta === undefined) return '<span class="text-ink-3 text-xs">—</span>';
    const good = invert ? delta < 0 : delta > 0;
    const cls = delta === 0 ? 'text-ink-3' : good ? 'up' : 'down';
    const icon = delta > 0 ? 'ti-arrow-up-right' : delta < 0 ? 'ti-arrow-down-right' : 'ti-minus';
    return `<span class="${cls} text-xs font-medium inline-flex items-center gap-0.5 num"><i class="ti ${icon}" aria-hidden="true"></i>${fmtDelta(delta, unit)}</span>`;
}

/* ---------------- KPI ---------------- */
function kpiTile(it, i, withSource) {
    return `<div class="reveal min-w-0" style="animation-delay:${i * 40}ms">
            <div class="flex items-center gap-1.5 text-xs text-ink-2 mb-1">
                ${withSource && it.source ? `<span class="source-tag">${SOURCE_LABEL[it.source] || ''}</span>` : ''}
                <span class="truncate" title="${esc(it.label)}">${esc(it.label)}</span>
            </div>
            <div class="flex items-end justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-[22px] leading-7 font-semibold num" data-count="${i}">—</div>
                    <div class="mt-0.5">${deltaHtml(it.delta, it.delta_unit, it.invert)}</div>
                </div>
                ${it.spark && it.spark.length > 2 ? `<div class="w-[72px] h-[30px] shrink-0" data-spark="${i}"></div>` : ''}
            </div>
        </div>`;
}

function renderKpis(el, data) {
    const indexed = data.items.map((it, i) => [it, i]);

    if (data.groups?.length) {
        // Gom theo nguồn: mỗi nguồn một khối có tiêu đề; khối rộng theo số chỉ số bên trong
        el.innerHTML = `<div class="kpi-groups">${data.groups
            .map((g) => {
                const items = indexed.filter(([it]) => it.source === g.source);
                if (!items.length) return '';
                return `<section class="kpi-group" style="--n:${items.length}">
                    <h4 class="kpi-group-title"><i class="ti ${esc(g.icon || '')}" aria-hidden="true"></i><span class="truncate">${esc(g.label)}</span></h4>
                    <div class="grid gap-x-5 gap-y-3" style="grid-template-columns: repeat(auto-fit, minmax(128px, 1fr))">
                        ${items.map(([it, i]) => kpiTile(it, i, false)).join('')}
                    </div>
                </section>`;
            })
            .join('')}</div>`;
    } else {
        el.innerHTML = `<div class="grid gap-x-5 gap-y-4" style="grid-template-columns: repeat(auto-fit, minmax(132px, 1fr))">
            ${indexed.map(([it, i]) => kpiTile(it, i, true)).join('')}
        </div>`;
    }

    const charts = [];
    data.items.forEach((it, i) => {
        countUp(el.querySelector(`[data-count="${i}"]`), it.value, it.format);
        const sparkEl = el.querySelector(`[data-spark="${i}"]`);
        if (sparkEl) charts.push(sparkline(sparkEl, it.spark));
    });
    return charts;
}

function sparkline(el, values) {
    const p = palette();
    const chart = echarts.init(el, null, { renderer: 'canvas' });
    chart.setOption({
        animationDuration: 600,
        grid: { left: 0, right: 0, top: 2, bottom: 2 },
        xAxis: { type: 'category', show: false, data: values.map((_, i) => i) },
        yAxis: { type: 'value', show: false, scale: true },
        series: [{ type: 'line', data: values, showSymbol: false, lineStyle: { width: 1.5, color: p.accent }, areaStyle: { color: p.accent, opacity: 0.08 } }],
    });
    return chart;
}

/* ---------------- Biểu đồ đường / cột theo ngày ---------------- */
function summaryHtml(summary) {
    if (!summary?.length) return '';
    return `<div class="flex flex-wrap gap-x-6 gap-y-2 mb-2">${summary
        .map(
            (s) => `<div>
            <div class="text-[11px] text-ink-3">${esc(s.label)}</div>
            <div class="flex items-baseline gap-2"><span class="text-[15px] font-semibold num">${fmt(s.value, s.format)}</span>${s.delta !== undefined ? deltaHtml(s.delta, s.delta_unit ?? '%', s.invert) : ''}</div>
        </div>`,
        )
        .join('')}</div>`;
}

function baseTooltip(p) {
    return {
        trigger: 'axis',
        backgroundColor: p.surface,
        borderColor: p.border,
        borderWidth: 1,
        padding: [8, 10],
        textStyle: { color: p.text, fontFamily: 'Be Vietnam Pro', fontSize: 12 },
        extraCssText: 'box-shadow: 0 8px 24px -6px rgba(0,0,0,.18); border-radius: 6px;',
        axisPointer: { type: 'line', lineStyle: { color: p.borderStrong, type: 'dashed' } },
    };
}

function axisStyle(p) {
    return {
        axisLine: { show: false },
        axisTick: { show: false },
        axisLabel: { color: p.text3, fontSize: 11, fontFamily: 'Be Vietnam Pro' },
        splitLine: { lineStyle: { color: p.border, type: [3, 3] } },
    };
}

function renderLine(el, data) {
    const p = palette();
    el.innerHTML = summaryHtml(data.summary) + '<div class="flex-1 min-h-[120px]" data-chart></div>';
    const chartEl = el.querySelector('[data-chart]');
    const chart = echarts.init(chartEl, null, { renderer: 'canvas' });

    let colorIdx = 0;
    const colorFor = (s) => {
        if (s.compare) return p.compare;
        if (s.tone === 'success') return p.success;
        if (s.tone === 'danger') return p.danger;
        if (s.tone === 'neutral') return p.series[4];
        if (s.tone === 'ink') return p.text; // màu chữ chính: tương phản tối đa trên cả nền sáng và tối
        return p.series[colorIdx++ % p.series.length];
    };
    const axes = data.axes?.length ? data.axes : [{ format: 'number' }];

    const series = data.series.map((s, i) => {
        const color = colorFor(s);
        const isBar = s.type === 'bar';
        const out = {
            name: s.name,
            type: isBar ? 'bar' : 'line',
            data: s.data,
            yAxisIndex: Math.min(s.axis || 0, axes.length - 1),
            color,
            emphasis: { focus: 'none' },
            z: s.compare ? 1 : s.tone === 'ink' ? 5 : 3,
        };
        if (isBar) {
            Object.assign(out, {
                barMaxWidth: 14,
                itemStyle: { color, opacity: s.muted ? 0.45 : s.soft ? 0.5 : s.axis ? 0.55 : 0.9, borderRadius: data.stacked || s.stack ? 0 : [2, 2, 0, 0] },
                stack: data.stacked ? 'all' : s.stack,
            });
        } else {
            Object.assign(out, {
                showSymbol: false,
                symbolSize: 6,
                smooth: 0.2,
                lineStyle: { width: s.compare ? 1.5 : s.tone === 'ink' ? 2.5 : 2, type: s.compare ? [4, 4] : 'solid', opacity: s.muted ? 0.55 : 1 },
                areaStyle: i === 0 && !s.compare && !data.stacked ? { color, opacity: 0.07 } : undefined,
            });
        }
        return out;
    });

    // Ghi chú sự kiện → đường dọc trên series đầu tiên
    if (data.annotations?.length && series[0]) {
        series[0].markLine = {
            symbol: 'none',
            silent: false,
            lineStyle: { color: p.text3, type: [2, 3], width: 1 },
            label: { formatter: (d) => d.name, color: p.text2, fontSize: 10, position: 'insideEndTop', fontFamily: 'Be Vietnam Pro' },
            data: data.annotations.map((a) => ({ xAxis: a.date, name: a.label })),
        };
    }

    chart.setOption({
        animationDuration: 800,
        animationEasing: 'cubicOut',
        grid: { left: 4, right: axes.length > 1 ? 4 : 8, top: 28, bottom: 4, containLabel: true },
        legend: {
            type: 'scroll',
            top: 0,
            left: 0,
            right: 0,
            pageIconSize: 9,
            pageTextStyle: { color: p.text3, fontSize: 10 },
            itemWidth: 12,
            itemHeight: 3,
            icon: 'rect',
            itemGap: 14,
            textStyle: { color: p.text2, fontSize: 11, fontFamily: 'Be Vietnam Pro' },
            inactiveColor: p.text3,
        },
        tooltip: {
            ...baseTooltip(p),
            formatter: (items) => {
                const date = data.x[items[0].dataIndex];
                const gran = data.granularity || 'day';
                const rows = items
                    .map((it) => {
                        const s = data.series[it.seriesIndex];
                        const f = axes[Math.min(s.axis || 0, axes.length - 1)].format;
                        const v = it.value === null || it.value === undefined ? '—' : fmt(Math.abs(it.value), f);
                        return `<div style="display:flex;align-items:center;gap:8px;justify-content:space-between;min-width:170px">
                            <span style="display:flex;align-items:center;gap:6px;color:${p.text2}"><span style="width:8px;height:8px;border-radius:2px;background:${it.color}"></span>${esc(it.seriesName)}</span>
                            <b style="font-weight:600">${v}</b></div>`;
                    })
                    .join('');
                return `<div style="font-weight:600;margin-bottom:6px">${periodLabel(date, gran)}</div>${rows}`;
            },
        },
        xAxis: {
            type: 'category',
            data: data.x,
            boundaryGap: series.some((s) => s.type === 'bar'),
            ...axisStyle(p),
            splitLine: { show: false },
            axisLabel: { ...axisStyle(p).axisLabel, formatter: (d) => shortDate(d, data.granularity), hideOverlap: true },
        },
        yAxis: axes.map((a, i) => ({
            type: 'value',
            inverse: !!a.inverse,
            scale: a.format === 'position',
            ...axisStyle(p),
            splitLine: { show: i === 0, lineStyle: { color: p.border, type: [3, 3] } },
            axisLabel: { ...axisStyle(p).axisLabel, formatter: (v) => fmtAxis(v, a.format) },
        })),
        series,
    });
    return [chart];
}

/* ---------------- Cột theo danh mục ---------------- */
function renderBar(el, data) {
    const p = palette();
    el.innerHTML = summaryHtml(data.summary) + '<div class="flex-1 min-h-[120px]" data-chart></div>';
    const chart = echarts.init(el.querySelector('[data-chart]'), null, { renderer: 'canvas' });
    const horizontal = !!data.horizontal;
    let ci = 0;

    const catAxis = {
        type: 'category',
        data: data.categories,
        inverse: horizontal,
        ...axisStyle(p),
        splitLine: { show: false },
        axisLabel: { ...axisStyle(p).axisLabel, color: p.text2, width: data.label_width || 96, overflow: 'truncate' },
    };
    const valAxis = {
        type: 'value',
        ...axisStyle(p),
        axisLabel: { ...axisStyle(p).axisLabel, formatter: (v) => fmtAxis(v, data.format) },
    };

    chart.setOption({
        animationDuration: 700,
        animationEasing: 'cubicOut',
        grid: { left: 4, right: 12, top: 28, bottom: 4, containLabel: true },
        legend: {
            top: 0,
            left: 0,
            itemWidth: 10,
            itemHeight: 10,
            icon: 'roundRect',
            textStyle: { color: p.text2, fontSize: 11, fontFamily: 'Be Vietnam Pro' },
        },
        tooltip: {
            ...baseTooltip(p),
            axisPointer: { type: 'shadow', shadowStyle: { color: p.surface3, opacity: 0.6 } },
            valueFormatter: (v) => fmt(v, data.format),
        },
        xAxis: horizontal ? valAxis : catAxis,
        yAxis: horizontal ? catAxis : valAxis,
        series: data.series.map((s) => {
            const color = s.compare ? p.compare : s.tone === 'neutral' ? p.series[4] : s.tone === 'muted' ? p.text3 : p.series[ci++ % p.series.length];
            const stacked = !!s.stack;
            // signed: tăng xanh, giảm đỏ; highlight[i] = false → thanh xám (không đáng chú ý)
            const barData = data.signed
                ? s.data.map((v, i) => ({
                      value: v,
                      itemStyle: {
                          color: data.highlight && !data.highlight[i] ? p.text3 : v < 0 ? p.danger : p.success,
                          opacity: data.highlight && !data.highlight[i] ? 0.45 : 1,
                          borderRadius: horizontal ? (v < 0 ? [2, 0, 0, 2] : [0, 2, 2, 0]) : [2, 2, 0, 0],
                      },
                  }))
                : s.data;
            return {
                name: s.name,
                type: 'bar',
                data: barData,
                color: data.signed ? p.text2 : color,
                barMaxWidth: horizontal ? (stacked ? 14 : 10) : 22,
                barGap: '25%',
                stack: s.stack,
                itemStyle: {
                    borderRadius: stacked ? 0 : horizontal ? [0, 2, 2, 0] : [2, 2, 0, 0],
                    opacity: s.soft ? 0.55 : s.tone === 'muted' ? 0.4 : 1,
                },
            };
        }),
    });
    return [chart];
}

/* ---------------- Heatmap ---------------- */
function renderHeatmap(el, data) {
    const p = palette();
    el.innerHTML = '<div class="flex-1 min-h-[140px]" data-chart></div>';
    const chart = echarts.init(el.querySelector('[data-chart]'), null, { renderer: 'canvas' });
    const values = data.data.map((d) => d[2]);
    chart.setOption({
        animationDuration: 600,
        grid: { left: 4, right: 8, top: 4, bottom: 32, containLabel: true },
        tooltip: {
            ...baseTooltip(p),
            trigger: 'item',
            formatter: (it) =>
                `<b>${data.y[it.value[1]]}, ${data.x[it.value[0]]}</b><br>${esc(data.value_label || 'Tỷ lệ tương tác')}: <b>${fmt(it.value[2], data.format)}</b><br><span style="color:${p.text3}">${fmt(it.value[3])} ${esc(data.count_label || 'bài')}</span>`,
        },
        xAxis: { type: 'category', data: data.x, ...axisStyle(p), splitLine: { show: false } },
        yAxis: { type: 'category', data: data.y, ...axisStyle(p), splitLine: { show: false } },
        visualMap: {
            dimension: 2,
            min: Math.min(...values),
            max: Math.max(...values),
            calculable: false,
            orient: 'horizontal',
            left: 'center',
            bottom: 0,
            itemWidth: 10,
            itemHeight: 120,
            text: ['Cao', 'Thấp'],
            textStyle: { color: p.text3, fontSize: 11 },
            inRange: { color: [p.surface3, p.accent] },
        },
        series: [
            {
                type: 'heatmap',
                data: data.data,
                itemStyle: { borderColor: p.surface, borderWidth: 2, borderRadius: 3 },
                emphasis: { itemStyle: { borderColor: p.text, borderWidth: 1 } },
            },
        ],
    });
    return [chart];
}

/* ---------------- Bảng (có sắp xếp) ---------------- */
function renderTable(el, data) {
    let sortKey = null;
    let dir = -1;
    const barCols = data.columns.filter((c) => c.bar).map((c) => c.key);
    const max = Object.fromEntries(barCols.map((k) => [k, Math.max(...data.rows.map((r) => r[k] || 0)) || 1]));

    const draw = () => {
        const rows = [...data.rows];
        if (sortKey) rows.sort((a, b) => ((a[sortKey] ?? -Infinity) > (b[sortKey] ?? -Infinity) ? 1 : -1) * dir);
        el.innerHTML = `<div class="flex-1 min-h-0 overflow-auto -mx-1"><table class="table">
            <thead><tr>${data.columns
                .map(
                    (c) =>
                        `<th data-key="${c.key}" class="${c.align === 'right' ? 'text-right' : ''}">${esc(c.label)}${sortKey === c.key ? `<i class="ti ti-chevron-${dir > 0 ? 'up' : 'down'} ml-0.5"></i>` : ''}</th>`,
                )
                .join('')}</tr></thead>
            <tbody>${rows
                .map(
                    (r) =>
                        `<tr>${data.columns
                            .map((c) => {
                                const v = r[c.key];
                                if (c.format === 'path' || (!c.format && typeof v === 'string')) {
                                    return `<td class="max-w-[260px] truncate" title="${esc(v)}">${esc(v)}</td>`;
                                }
                                const signed = c.format === 'signed' || c.format === 'signed_decimal';
                                const tone = signed && v ? (v > 0 ? 'up' : 'down') : '';
                                const bar = c.bar
                                    ? `<div class="h-[3px] mt-1 rounded-full bg-surface-3"><div class="h-full rounded-full" style="width:${Math.round(((v || 0) / max[c.key]) * 100)}%;background:var(--accent)"></div></div>`
                                    : '';
                                return `<td class="num ${c.align === 'right' ? 'text-right' : ''} ${tone}">${fmt(v, c.format)}${bar}</td>`;
                            })
                            .join('')}</tr>`,
                )
                .join('')}</tbody></table></div>`;
        el.querySelectorAll('th').forEach((th) =>
            th.addEventListener('click', () => {
                const k = th.dataset.key;
                dir = sortKey === k ? -dir : -1;
                sortKey = k;
                draw();
            }),
        );
    };
    draw();
    return [];
}

/* ---------------- Bài đăng ---------------- */
function renderPosts(el, data) {
    if (!data.items.length) {
        el.innerHTML = emptyState('Không có bài đăng trong kỳ.');
        return [];
    }
    el.innerHTML = `<ul class="flex-1 min-h-0 overflow-auto divide-y divide-line -mx-1">${data.items
        .map(
            (p, i) => `<li class="reveal flex gap-3 py-2.5 px-1" style="animation-delay:${i * 30}ms">
            <div class="w-12 h-12 shrink-0 rounded-md bg-surface-3 overflow-hidden flex items-center justify-center">
                ${p.thumbnail ? `<img src="${esc(p.thumbnail)}" alt="" loading="lazy" referrerpolicy="no-referrer" class="w-full h-full object-cover">` : '<i class="ti ti-photo text-ink-3"></i>'}
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-[13px] leading-5 line-clamp-2">${esc(p.message || '(Không có nội dung)')}</p>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mt-1 text-xs text-ink-2">
                    <span class="text-ink-3">${p.published_at ? new Date(p.published_at).toLocaleDateString('vi-VN') : ''}</span>
                    ${data.metrics.map((m) => `<span><span class="text-ink-3">${esc(m.label)}</span> <b class="font-medium text-ink num">${fmt(p[m.key], m.format)}</b></span>`).join('')}
                    ${p.permalink ? `<a href="${esc(p.permalink)}" target="_blank" rel="noopener" class="ml-auto text-ink-3 hover:text-accent" title="Mở bài đăng"><i class="ti ti-external-link"></i></a>` : ''}
                </div>
            </div>
        </li>`,
        )
        .join('')}</ul>`;
    return [];
}

/* ---------------- Danh sách cảnh báo ---------------- */
function renderList(el, data) {
    if (!data.items.length) {
        el.innerHTML = `<div class="h-full flex flex-col items-center justify-center text-center gap-2 py-6">
            <i class="ti ti-circle-check text-2xl" style="color:var(--success)"></i>
            <p class="text-[13px] text-ink-2">${esc(data.empty_message)}</p></div>`;
        return [];
    }
    el.innerHTML = `<ul class="flex-1 min-h-0 overflow-auto space-y-2">${data.items
        .map(
            (it, i) => `<li class="reveal flex items-start gap-3 p-2.5 rounded-md bg-surface-2" style="animation-delay:${i * 40}ms">
            <i class="ti ${it.delta > 0 ? 'ti-trending-up up' : 'ti-trending-down down'} text-lg mt-0.5"></i>
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2"><span class="text-[13px] font-medium">${esc(it.title)}</span><span class="source-tag">${SOURCE_LABEL[it.source] || ''}</span></div>
                <p class="text-xs text-ink-2 mt-0.5">${esc(it.detail)}</p>
            </div>
            <span class="${it.delta > 0 ? 'up' : 'down'} text-[13px] font-semibold num">${fmtDelta(it.delta)}</span>
        </li>`,
        )
        .join('')}</ul>`;
    return [];
}
