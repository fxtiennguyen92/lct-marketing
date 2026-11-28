import Alpine from 'alpinejs';
import { dashboard, report } from './dashboard';
import { setTheme, toggleTheme, currentTheme } from './theme';

window.Alpine = Alpine;

Alpine.data('dashboard', dashboard);
Alpine.data('report', report);

// Nút đổi theme dùng chung cho mọi trang
Alpine.data('themeToggle', () => ({
    theme: currentTheme(),
    toggle() {
        toggleTheme();
        this.theme = currentTheme();
    },
}));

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
