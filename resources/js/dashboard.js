import { GridStack } from 'gridstack';
import { renderWidget } from './renderers';
import { currentTheme } from './theme';
import { esc } from './format';

const csrf = () => document.querySelector('meta[name="csrf-token"]').content;

async function api(url, { method = 'GET', body } = {}) {
    const res = await fetch(url, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : undefined,
        credentials: 'same-origin',
    });
    if (res.status === 419 || res.status === 401) {
        window.location.reload();
        throw new Error('Phiên đăng nhập đã hết hạn.');
    }
    if (!res.ok) throw new Error(`Lỗi ${res.status}`);
    return res.status === 204 ? null : res.json();
}

/**
 * Bộ điều khiển dashboard: lưới widget, khoảng thời gian, chế độ chỉnh sửa, xuất ảnh/PDF.
 */
export function dashboard(config) {
    return {
        widgets: config.widgets,
        catalog: config.catalog,
        sources: config.sources,
        range: config.range,
        editing: false,
        addOpen: false,
        exportOpen: false,
        exportSelection: [],
        toast: null,
        grid: null,
        instances: new Map(), // id → { charts, data }
        saveTimer: null,

        init() {
            const mq = matchMedia('(max-width: 767px)');
            this.mobile = mq.matches;
            // Đổi giữa mobile và desktop → tải lại để dựng đúng kiểu bố cục
            mq.addEventListener('change', () => window.location.reload());

            window.addEventListener('themechange', () => this.rerenderAll());
            let rt;
            window.addEventListener('resize', () => {
                clearTimeout(rt);
                rt = setTimeout(() => this.resizeAll(), 120);
            });

            if (this.mobile) {
                // Mobile: không kéo thả, xếp 1 cột theo thứ tự đọc của bố cục desktop
                this.$refs.grid.classList.add('stack-mobile');
                [...this.widgets].sort((a, b) => a.y - b.y || a.x - b.x).forEach((w) => this.mount(w));
                return;
            }

            this.grid = GridStack.init(
                {
                    column: 12,
                    cellHeight: 64,
                    margin: 0,
                    float: false,
                    animate: true,
                    staticGrid: true,
                    handle: '.widget-drag',
                    // Máy tính bảng: 6 cột
                    columnOpts: { breakpointForWindow: true, breakpoints: [{ w: 1100, c: 6 }], layout: 'list' },
                },
                this.$refs.grid,
            );

            this.widgets.forEach((w) => this.mount(w));
            this.grid.on('change', () => this.scheduleSave());
            this.grid.on('resizestop', (_e, el) => this.resizeOne(+el.gridstackNode.id));
        },

        /* ---------- Widget ---------- */
        mount(w) {
            const el = document.createElement('div');
            el.innerHTML = `<div class="grid-stack-item-content"><section class="widget" data-widget="${w.id}" aria-label="${esc(w.title)}">
                <header class="widget-head">
                    <i class="ti ti-grip-vertical widget-drag text-ink-3 text-base -ml-1" aria-hidden="true" style="display:none"></i>
                    <h2 class="widget-title" title="${esc(w.description)}">${esc(w.title)}</h2>
                    ${w.provider ? `<span class="source-tag">${({ ga4: 'GA4', gsc: 'GSC', facebook: 'FB', instagram: 'IG' })[w.provider]}</span>` : ''}
                    <span class="ml-auto hidden sm:inline text-[11px] text-ink-3 truncate" data-meta></span>
                    <button type="button" class="btn btn-ghost btn-icon btn-sm ml-auto sm:ml-0" data-png title="Tải ảnh PNG" aria-label="Tải ảnh PNG"><i class="ti ti-photo-down"></i></button>
                    <button type="button" class="btn btn-ghost btn-icon btn-sm" data-remove title="Gỡ widget" aria-label="Gỡ widget" style="display:none"><i class="ti ti-x"></i></button>
                </header>
                <div class="widget-body" data-body>${skeleton()}</div>
            </section></div>`;
            // Gridstack 11+: gắn phần tử vào lưới rồi gọi makeWidget (addWidget không nhận HTMLElement nữa)
            el.className = 'grid-stack-item';
            el.setAttribute('gs-id', String(w.id));
            this.$refs.grid.appendChild(el);
            if (this.mobile) {
                el.style.height = mobileHeight(w);
                this.syncEditingUi(el);
                this.load(w);
                return;
            }
            this.grid.makeWidget(el, { id: String(w.id), x: w.x, y: w.y, w: w.w, h: w.h, minW: w.minW, minH: w.minH });
            el.querySelector('[data-png]').addEventListener('click', () => this.exportPng(w.id));
            el.querySelector('[data-remove]').addEventListener('click', () => this.remove(w.id));
            this.syncEditingUi(el);
            this.load(w);
        },

        async load(w) {
            const section = this.section(w.id);
            if (!section) return;
            const body = section.querySelector('[data-body]');
            const meta = section.querySelector('[data-meta]');
            this.dispose(w.id);
            body.innerHTML = skeleton();

            try {
                const res = await api(`${w.dataUrl}?${this.query()}`);
                if (res.state === 'not_connected') {
                    meta.textContent = '';
                    body.innerHTML = notConnected(res);
                    this.instances.set(w.id, { charts: [], data: null });
                    return;
                }
                meta.textContent = res.lastSynced ? `Cập nhật ${res.lastSynced}` : '';
                const charts = renderWidget(body, res.data);
                this.instances.set(w.id, { charts, data: res.data });
            } catch (e) {
                body.innerHTML = `<div class="h-full flex flex-col items-center justify-center gap-2 text-center">
                    <p class="text-[13px] text-ink-2">Không tải được dữ liệu.</p>
                    <button type="button" class="btn btn-sm">Thử lại</button></div>`;
                body.querySelector('button').addEventListener('click', () => this.load(w));
            }
        },

        section(id) {
            return this.$refs.grid.querySelector(`[data-widget="${id}"]`);
        },

        dispose(id) {
            this.instances.get(id)?.charts.forEach((c) => c.dispose());
            this.instances.delete(id);
        },

        reloadAll() {
            this.widgets.forEach((w) => this.load(w));
        },

        /** Đổi theme: vẽ lại từ dữ liệu đã có, không gọi lại server. */
        rerenderAll() {
            this.widgets.forEach((w) => {
                const inst = this.instances.get(w.id);
                if (!inst?.data) return;
                inst.charts.forEach((c) => c.dispose());
                inst.charts = renderWidget(this.section(w.id).querySelector('[data-body]'), inst.data);
            });
        },

        resizeAll() {
            this.instances.forEach((inst) => inst.charts.forEach((c) => c.resize()));
        },

        resizeOne(id) {
            this.instances.get(id)?.charts.forEach((c) => c.resize({ animation: { duration: 200 } }));
        },

        /* ---------- Chỉnh sửa bố cục ---------- */
        toggleEdit() {
            if (this.mobile) {
                this.notify('Sắp xếp widget trên máy tính. Trên điện thoại widget hiển thị theo thứ tự đó.');
                return;
            }
            this.editing = !this.editing;
            this.grid.setStatic(!this.editing);
            this.$refs.grid.querySelectorAll('.grid-stack-item').forEach((el) => this.syncEditingUi(el));
            if (!this.editing) this.saveLayout();
        },

        syncEditingUi(el) {
            el.querySelector('.widget-drag').style.display = this.editing ? '' : 'none';
            el.querySelector('[data-remove]').style.display = this.editing ? '' : 'none';
        },

        scheduleSave() {
            clearTimeout(this.saveTimer);
            this.saveTimer = setTimeout(() => this.saveLayout(), 600);
            setTimeout(() => this.resizeAll(), 320);
        },

        async saveLayout() {
            // Chỉ lưu bố cục 12 cột (desktop), không để bố cục tablet/mobile ghi đè
            if (!this.grid || this.grid.getColumn() !== 12) return;
            const items = this.grid.save(false).map((n) => ({ id: +n.id, x: n.x ?? 0, y: n.y ?? 0, w: n.w ?? 1, h: n.h ?? 1 }));
            if (!items.length) return;
            try {
                await api(config.urls.layout, { method: 'PUT', body: { items } });
            } catch {
                this.notify('Không lưu được bố cục. Thử lại sau.');
            }
        },

        async add(type) {
            try {
                const res = await api(config.urls.store, { method: 'POST', body: { type } });
                this.widgets.push(res.widget);
                this.mount(res.widget);
                this.addOpen = false;
                if (res.source && !res.source.ready) this.notify(`Đã thêm widget. Nguồn dữ liệu: ${res.source.status}.`);
                requestAnimationFrame(() => this.section(res.widget.id)?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
            } catch {
                this.notify('Không thêm được widget.');
            }
        },

        async remove(id) {
            const w = this.widgets.find((x) => x.id === id);
            if (!w) return;
            this.dispose(id);
            const el = this.$refs.grid.querySelector(`.grid-stack-item[gs-id="${id}"]`);
            if (el && this.grid) this.grid.removeWidget(el);
            else el?.remove();
            this.widgets = this.widgets.filter((x) => x.id !== id);
            try {
                await api(w.deleteUrl, { method: 'DELETE' });
            } catch {
                this.notify('Không gỡ được widget.');
            }
        },

        isAdded(type) {
            return this.widgets.some((w) => w.type === type);
        },

        sourceReady(provider) {
            return !provider || this.sources[provider]?.ready;
        },

        /* ---------- Khoảng thời gian ---------- */
        query() {
            const p = new URLSearchParams({ range: this.range.preset, compare: this.range.compare });
            if (this.range.preset === 'custom') {
                p.set('from', this.range.from);
                p.set('to', this.range.to);
            }
            return p.toString();
        },

        setPreset(preset) {
            this.range.preset = preset;
            if (preset !== 'custom') this.applyRange();
        },

        applyRange() {
            if (this.range.preset === 'custom' && (!this.range.from || !this.range.to || this.range.from > this.range.to)) {
                this.notify('Ngày bắt đầu phải trước ngày kết thúc.');
                return;
            }
            history.replaceState(null, '', `?${this.query()}`);
            this.reloadAll();
        },

        /* ---------- Xuất ---------- */
        exportPng(id) {
            const inst = this.instances.get(id);
            const w = this.widgets.find((x) => x.id === id);
            const main = inst?.charts.find((c) => c.getDom().offsetHeight > 60) || inst?.charts[0];
            if (!main) {
                this.notify('Widget này không có biểu đồ để xuất ảnh.');
                return;
            }
            const bg = getComputedStyle(document.documentElement).getPropertyValue('--surface').trim();
            const url = main.getDataURL({ type: 'png', pixelRatio: 2, backgroundColor: bg });
            const a = document.createElement('a');
            a.href = url;
            a.download = `${slug(w.title)}-${this.range.preset}.png`;
            a.click();
        },

        openExport() {
            this.exportSelection = this.widgets.map((w) => w.id);
            this.exportOpen = true;
        },

        exportPdf() {
            if (!this.exportSelection.length) {
                this.notify('Chọn ít nhất một widget.');
                return;
            }
            const p = new URLSearchParams(this.query());
            p.set('widgets', this.exportSelection.join(','));
            p.set('theme', 'light');
            p.set('print', '1');
            window.open(`${config.urls.report}?${p.toString()}`, '_blank');
            this.exportOpen = false;
        },

        notify(message) {
            this.toast = message;
            clearTimeout(this._toastTimer);
            this._toastTimer = setTimeout(() => (this.toast = null), 3500);
        },

        theme: currentTheme(),
    };
}

/** Chiều cao widget trên mobile theo loại nội dung. */
function mobileHeight(w) {
    const map = {
        kpi_overview: 'auto',
        anomalies: 'auto',
        ig_overview: '680px',
        fb_top_posts: '460px',
        ga4_landing_pages: '400px',
        gsc_opportunities: '400px',
        gsc_movers: '400px',
        ga4_devices: '260px',
        fb_heatmap: '360px',
    };
    return map[w.type] || '330px';
}

function skeleton() {
    return `<div class="h-full flex flex-col gap-3 pt-1" aria-busy="true">
        <div class="skeleton h-4 w-1/3"></div>
        <div class="skeleton flex-1 min-h-[40px]"></div>
    </div>`;
}

function notConnected(res) {
    return `<div class="h-full flex flex-col items-center justify-center text-center gap-2 py-4">
        <i class="ti ti-plug-connected-x text-2xl text-ink-3" aria-hidden="true"></i>
        <p class="text-[13px] font-medium">${esc(res.providerLabel)}: ${esc(res.status)}</p>
        ${res.message ? `<p class="text-xs text-ink-2 max-w-[300px]">${esc(res.message)}</p>` : ''}
        ${res.connectUrl ? `<a href="${esc(res.connectUrl)}" class="btn btn-sm mt-1"><i class="ti ti-plug"></i>Kết nối ${esc(res.providerLabel)}</a>` : '<p class="text-xs text-ink-3">Liên hệ quản lý để kết nối nguồn này.</p>'}
    </div>`;
}

function slug(s) {
    return s
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/đ/g, 'd')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/(^-|-$)/g, '');
}

/**
 * Trang báo cáo in: vẽ widget theo thứ tự, 1 cột, rồi mở hộp thoại in.
 */
export function report(config) {
    return {
        async init() {
            const query = new URLSearchParams(window.location.search);
            query.delete('widgets');
            query.delete('print');
            query.delete('theme');
            await Promise.all(
                config.widgets.map(async (w) => {
                    const body = this.$root.querySelector(`[data-report-widget="${w.id}"]`);
                    try {
                        const res = await api(`${w.dataUrl}?${query}`);
                        if (res.state !== 'ok') {
                            body.innerHTML = `<p class="text-[13px] text-ink-2">${esc(res.providerLabel)}: ${esc(res.status)}</p>`;
                            return;
                        }
                        // Tắt animation để ảnh in đầy đủ
                        renderWidget(body, res.data).forEach((c) => c.setOption({ animation: false }));
                    } catch {
                        body.innerHTML = '<p class="text-[13px] text-ink-2">Không tải được dữ liệu.</p>';
                    }
                }),
            );
            if (config.autoPrint) setTimeout(() => window.print(), 500);
        },
    };
}
