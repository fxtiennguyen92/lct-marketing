const KEY = 'limar-theme';

export function currentTheme() {
    return document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
}

export function setTheme(theme) {
    document.documentElement.dataset.theme = theme;
    try {
        localStorage.setItem(KEY, theme);
    } catch {}
    window.dispatchEvent(new CustomEvent('themechange', { detail: theme }));
}

export function toggleTheme() {
    setTheme(currentTheme() === 'dark' ? 'light' : 'dark');
}

/** Đọc bảng màu hiện tại từ biến CSS để ECharts dùng chung một nguồn với giao diện. */
export function palette() {
    const s = getComputedStyle(document.documentElement);
    const v = (n) => s.getPropertyValue(n).trim();
    return {
        bg: v('--bg'),
        surface: v('--surface'),
        surface3: v('--surface-3'),
        border: v('--border'),
        borderStrong: v('--border-strong'),
        text: v('--text'),
        text2: v('--text-2'),
        text3: v('--text-3'),
        accent: v('--accent'),
        success: v('--success'),
        danger: v('--danger'),
        warning: v('--warning'),
        compare: v('--compare'),
        series: [1, 2, 3, 4, 5, 6].map((i) => v(`--series-${i}`)),
    };
}
