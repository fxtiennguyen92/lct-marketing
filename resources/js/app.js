import Alpine from 'alpinejs';
import { dashboard } from './dashboard';
import { widgetDetail } from './detail';
import { radarChart, radarLab, radarToggle } from './radar';
import { sideNav } from './side-nav';
import { progressMapping } from './progress';
import { seoCheckRun } from './seocheck';
import { mktBrief, mktGenerate, mktCalendar } from './mktplan';
import { setTheme, toggleTheme, currentTheme } from './theme';
import './drag-scroll';

window.Alpine = Alpine;

Alpine.data('dashboard', dashboard);
Alpine.data('widgetDetail', widgetDetail);
Alpine.data('radarChart', radarChart);
Alpine.data('radarLab', radarLab);
Alpine.data('radarToggle', radarToggle);
Alpine.data('sideNav', sideNav);
Alpine.data('progressMapping', progressMapping);
Alpine.data('seoCheckRun', seoCheckRun);
Alpine.data('mktBrief', mktBrief);
Alpine.data('mktGenerate', mktGenerate);
Alpine.data('mktCalendar', mktCalendar);

// Nút đổi theme dùng chung cho mọi trang
/**
 * Form đang gửi: khoá các ô nhập (readonly, vì ô "disabled" sẽ không được gửi đi), chặn bấm lần hai,
 * nút chuyển sang biểu tượng đang tải. Quay lại trang bằng nút Back thì mở khoá lại.
 */
// Bảng cuộn ngang: gắn class để hiện bóng mờ ở cột đầu (cột cố định) khi đã cuộn
document.addEventListener(
    'scroll',
    (e) => {
        const el = e.target;
        if (el instanceof HTMLElement && el.querySelector('table.table')) el.classList.toggle('scrolled-x', el.scrollLeft > 0);
    },
    { capture: true, passive: true },
);

Alpine.data('busyForm', () => ({
    busy: false,
    submit(event) {
        if (this.busy) {
            event.preventDefault();
            return;
        }
        this.busy = true;
        this.$root.querySelectorAll('input:not([type=hidden]), textarea').forEach((el) => (el.readOnly = true));
    },
    reset() {
        this.busy = false;
        this.$root.querySelectorAll('input, textarea').forEach((el) => (el.readOnly = false));
    },
}));

Alpine.data('themeToggle', () => ({
    theme: currentTheme(),
    toggle() {
        toggleTheme();
        this.theme = currentTheme();
    },
}));

// Đổi bảng màu (mặc định H — Mist blue). Khách hàng: lưu lên server theo tài khoản.
// Quản trị/quản lý: lưu trong localStorage của trình duyệt (đọc lại ở partials/head).
Alpine.data('paletteSwitcher', (saveUrl, persist) => ({
    open: false,
    current: document.documentElement.dataset.palette || 'h',
    choose(palette) {
        this.current = palette;
        this.open = false;
        document.documentElement.dataset.palette = palette;
        window.dispatchEvent(new CustomEvent('themechange', { detail: palette }));
        if (!persist) {
            try {
                localStorage.setItem('limar-palette', palette);
            } catch {}
            return;
        }
        fetch(saveUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ palette }),
        }).catch(() => {});
    },
}));

// Thông báo ngắn tự ẩn. Gọi từ JS: window.toast('Đã lưu') hoặc window.toast('Lỗi…', 'error')
Alpine.data('toaster', (initial) => ({
    items: [],
    seq: 0,
    init() {
        if (initial) this.push({ message: initial });
    },
    push(detail) {
        const t = { id: ++this.seq, message: detail.message, tone: detail.tone || 'success', duration: detail.duration || 4000, show: true, paused: false, left: 0, started: 0, timer: null };
        t.left = t.duration;
        this.items.push(t);
        this.$nextTick(() => this.resume(this.items.find((x) => x.id === t.id)));
        // Tối đa 3 thông báo cùng lúc
        this.items.filter((x) => x.show).slice(0, -3).forEach((x) => this.dismiss(x));
    },
    pause(t) {
        if (!t || t.paused) return;
        clearTimeout(t.timer);
        t.left -= Date.now() - t.started;
        t.paused = true;
    },
    resume(t) {
        if (!t) return;
        t.paused = false;
        t.started = Date.now();
        clearTimeout(t.timer);
        t.timer = setTimeout(() => this.dismiss(t), Math.max(400, t.left));
    },
    dismiss(t) {
        clearTimeout(t.timer);
        t.show = false;
        setTimeout(() => (this.items = this.items.filter((x) => x.id !== t.id)), 250);
    },
}));
window.toast = (message, tone = 'success') => window.dispatchEvent(new CustomEvent('toast', { detail: { message, tone } }));

// Kiểm tra kết nối nguồn dữ liệu (trang Nguồn dữ liệu)
Alpine.data('sourceTest', (url) => ({
    testing: false,
    result: null,
    async run() {
        this.testing = true;
        this.result = null;
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            });
            this.result = await res.json();
        } catch {
            this.result = { ok: false, label: 'Lỗi', message: 'Không gọi được máy chủ.' };
        } finally {
            this.testing = false;
        }
    },
}));

window.setTheme = setTheme;
Alpine.start();
