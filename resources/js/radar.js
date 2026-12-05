import * as echarts from 'echarts/core';
import { LineChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';
import { palette } from './theme';

echarts.use([LineChart, GridComponent, TooltipComponent, CanvasRenderer]);

const csrf = () => document.querySelector('meta[name=csrf-token]')?.content;

/** Biểu đồ đường đơn giản cho trang Radar: series = [{date, value}] */
export function radarChart(series, name = 'Giá trị') {
    return {
        chart: null,
        init() {
            if (!series.length) return;
            this.chart = echarts.init(this.$el);
            this.draw();
            const ro = new ResizeObserver(() => this.chart?.resize());
            ro.observe(this.$el);
            window.addEventListener('themechange', () => this.draw());
        },
        draw() {
            const p = palette();
            this.chart.setOption(
                {
                    grid: { left: 8, right: 16, top: 16, bottom: 8, containLabel: true },
                    tooltip: { trigger: 'axis', backgroundColor: p.surface, borderColor: p.border, textStyle: { color: p.text } },
                    xAxis: { type: 'category', data: series.map((s) => s.date), axisLabel: { color: p.text3 }, axisLine: { lineStyle: { color: p.border } } },
                    yAxis: { type: 'value', axisLabel: { color: p.text3 }, splitLine: { lineStyle: { color: p.border } } },
                    series: [{ name, type: 'line', smooth: true, showSymbol: series.length < 40, data: series.map((s) => s.value), itemStyle: { color: p.accent }, areaStyle: { opacity: 0.08 } }],
                },
                true,
            );
        },
    };
}

/** Trang Thử nghiệm: chấm điểm và tạo ý tưởng bằng AI ngay trên web */
export function radarLab(urls) {
    return {
        busy: '',
        error: '',
        rows: [],
        ideas: [],
        ideasFor: '',
        async post(url, extra = {}) {
            const form = new FormData(this.$refs.form);
            Object.entries(extra).forEach(([k, v]) => form.set(k, v));
            const res = await fetch(url, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json' }, body: form });
            const json = await res.json().catch(() => ({}));
            if (!res.ok || !json.ok) throw new Error(json.message || `Lỗi ${res.status}`);
            return json;
        },
        async score() {
            this.busy = 'score';
            this.error = '';
            try {
                this.rows = (await this.post(urls.score)).rows;
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = '';
            }
        },
        async makeIdeas(trendId) {
            this.busy = 'ideas-' + trendId;
            this.error = '';
            try {
                const json = await this.post(urls.ideas, { trend_id: trendId });
                this.ideas = json.ideas;
                this.ideasFor = json.trend;
                this.$nextTick(() => this.$refs.ideas?.scrollIntoView({ behavior: 'smooth' }));
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = '';
            }
        },
    };
}

/** Nút gửi nhanh (ẩn/ghim trend, phản hồi) không tải lại trang */
export function radarToggle(url, field, initial) {
    return {
        value: initial,
        async toggle() {
            const next = !this.value;
            const res = await fetch(url, {
                method: 'PATCH',
                headers: { 'X-CSRF-TOKEN': csrf(), Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ [field]: next }),
            });
            if (res.ok) this.value = next;
        },
    };
}

/**
 * Menu trái của Radar: thu gọn cả menu (chỉ còn icon) và thu gọn từng nhóm.
 * Trạng thái nhớ trong localStorage (mỗi trình duyệt một trạng thái).
 */
export function radarNav() {
    const KEY = 'radar.nav';
    const load = () => {
        try {
            return JSON.parse(localStorage.getItem(KEY)) || {};
        } catch {
            return {};
        }
    };
    const saved = load();
    const mq = window.matchMedia('(min-width: 1024px)');

    return {
        collapsed: !!saved.collapsed,
        closed: saved.closed || {},
        desktop: mq.matches,
        init() {
            mq.addEventListener('change', (e) => (this.desktop = e.matches));
            // Màn hình nhỏ: cuộn dải menu tới mục đang xem
            if (!this.desktop) {
                this.$nextTick(() => this.$el.querySelector('nav [aria-current]')?.scrollIntoView({ inline: 'center', block: 'nearest' }));
            }
        },
        save() {
            try {
                localStorage.setItem(KEY, JSON.stringify({ collapsed: this.collapsed, closed: this.closed }));
            } catch {
                /* trình duyệt chặn lưu trữ: bỏ qua */
            }
        },
        toggle() {
            this.collapsed = !this.collapsed;
            this.save();
        },
        isOpen(group) {
            return !this.closed[group];
        },
        toggleGroup(group) {
            this.closed = { ...this.closed, [group]: !this.closed[group] };
            this.save();
        },
    };
}
