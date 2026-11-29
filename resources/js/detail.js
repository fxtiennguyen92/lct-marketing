import { renderWidget } from './renderers';
import { rangeControls } from './range';
import { fmt, longDate } from './format';

const PER_PAGE = 50;

/**
 * Trang chi tiết widget: biểu đồ + toàn bộ dữ liệu dạng bảng (ẩn/hiện cột, sắp xếp, tìm, phân trang) + xuất Excel.
 */
export function widgetDetail(config) {
    return {
        ...rangeControls(),
        range: config.range,
        widget: config.widget,
        state: 'loading', // loading | ok | not_connected | error
        info: null,
        chartKind: null,
        tables: [],
        charts: [],

        init() {
            this.load();
            window.addEventListener('themechange', () => this.renderChart());
            let t;
            window.addEventListener('resize', () => {
                clearTimeout(t);
                t = setTimeout(() => this.charts.forEach((c) => c.resize()), 120);
            });
        },

        onRangeChange() {
            this.load();
        },

        exportUrl() {
            return `${config.urls.export}?${this.query()}`;
        },

        backUrl() {
            return `${config.urls.dashboard}?${this.query()}`;
        },

        async load() {
            this.state = 'loading';
            try {
                const res = await fetch(`${config.urls.detail}?${this.query()}`, { headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error(res.status);
                const json = await res.json();
                if (json.state !== 'ok') {
                    this.info = json;
                    this.state = 'not_connected';
                    return;
                }
                this.payload = json.data;
                this.chartKind = json.data?.kind;
                this.tables = (json.tables || []).map((t, i) => this.prepare(t, i));
                this.state = 'ok';
                this.$nextTick(() => this.renderChart());
            } catch {
                this.state = 'error';
            }
        },

        /** Widget dạng bảng/danh sách được server đổi sang biểu đồ cột; "empty" vẫn hiện để báo chưa có dữ liệu. */
        hasChart() {
            return ['line', 'bar', 'heatmap', 'kpis', 'composite', 'empty'].includes(this.chartKind);
        },

        renderChart() {
            this.charts.forEach((c) => c.dispose());
            this.charts = [];
            if (!this.hasChart() || !this.$refs.chart) return;
            this.charts = renderWidget(this.$refs.chart, this.payload);
        },

        prepare(t, i) {
            // Nhớ lựa chọn cột theo widget + bảng
            const key = `limar-cols:${this.widget.type}:${i}`;
            let saved = null;
            try {
                saved = JSON.parse(localStorage.getItem(key));
            } catch {}
            return {
                ...t,
                storageKey: key,
                columns: t.columns.map((c) => ({ ...c, visible: saved ? saved.includes(c.key) : !c.hidden })),
                sortKey: null,
                sortDir: 'desc',
                search: '',
                page: 1,
                colsOpen: false,
            };
        },

        visibleColumns(t) {
            return t.columns.filter((c) => c.visible);
        },

        toggleColumn(t, c) {
            if (c.visible && this.visibleColumns(t).length === 1) return; // luôn giữ ít nhất 1 cột
            c.visible = !c.visible;
            try {
                localStorage.setItem(t.storageKey, JSON.stringify(t.columns.filter((x) => x.visible).map((x) => x.key)));
            } catch {}
        },

        resetColumns(t) {
            t.columns.forEach((c) => (c.visible = !c.hidden));
            try {
                localStorage.removeItem(t.storageKey);
            } catch {}
        },

        sortBy(t, c) {
            if (t.sortKey === c.key) {
                t.sortDir = t.sortDir === 'desc' ? 'asc' : 'desc';
            } else {
                t.sortKey = c.key;
                // chữ: A→Z trước; số: lớn → nhỏ trước
                t.sortDir = ['text', 'url', 'date', 'datetime'].includes(c.format) ? 'asc' : 'desc';
            }
            t.page = 1;
        },

        filtered(t) {
            let rows = t.rows;
            const q = t.search.trim().toLowerCase();
            if (q) {
                const textCols = t.columns.filter((c) => ['text', 'url'].includes(c.format)).map((c) => c.key);
                rows = rows.filter((r) => textCols.some((k) => String(r[k] ?? '').toLowerCase().includes(q)));
            }
            if (t.sortKey) {
                const k = t.sortKey;
                const dir = t.sortDir === 'asc' ? 1 : -1;
                rows = [...rows].sort((a, b) => {
                    const x = a[k];
                    const y = b[k];
                    if (x === null || x === undefined) return 1;
                    if (y === null || y === undefined) return -1;
                    return (typeof x === 'number' && typeof y === 'number' ? x - y : String(x).localeCompare(String(y), 'vi')) * dir;
                });
            }
            return rows;
        },

        pageRows(t) {
            const start = (t.page - 1) * PER_PAGE;
            return this.filtered(t).slice(start, start + PER_PAGE);
        },

        pages(t) {
            return Math.max(1, Math.ceil(this.filtered(t).length / PER_PAGE));
        },

        pageLabel(t) {
            const total = this.filtered(t).length;
            if (!total) return '0 dòng';
            const start = (t.page - 1) * PER_PAGE + 1;
            return `${start.toLocaleString('vi-VN')}–${Math.min(total, t.page * PER_PAGE).toLocaleString('vi-VN')} / ${total.toLocaleString('vi-VN')} dòng`;
        },

        hasSearch(t) {
            return t.columns.some((c) => c.format === 'text') && t.rows.length > 10;
        },

        cell(t, row, c) {
            const v = row[c.key];
            const format = row[`${c.key}__format`] || c.format;
            if (v === null || v === undefined || v === '') return '—';
            switch (format) {
                case 'text':
                case 'url':
                    return String(v);
                case 'date': {
                    const [y, m, d] = String(v).split('-');
                    if (t.granularity === 'month') return `Tháng ${+m}/${y}`;
                    if (t.granularity === 'week') return `Tuần ${d}/${m}/${y}`;
                    return longDate(String(v));
                }
                case 'datetime':
                    return new Date(v).toLocaleString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
                default:
                    return fmt(v, format);
            }
        },

        tone(row, c) {
            const v = row[c.key];
            if (!['signed', 'signed_decimal'].includes(c.format) || !v) return '';
            return v > 0 ? 'up' : 'down';
        },
    };
}
