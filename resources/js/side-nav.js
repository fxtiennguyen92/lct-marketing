/**
 * Menu trái dùng chung (components/side-nav.blade.php): thu gọn cả menu thành cột icon và thu gọn từng nhóm.
 * Trạng thái nhớ trong localStorage theo `key` (mỗi khu vực một trạng thái, mỗi trình duyệt một trạng thái).
 */
export function sideNav(key = 'nav') {
    const storageKey = `sidenav.${key}`;
    let saved = {};
    try {
        saved = JSON.parse(localStorage.getItem(storageKey)) || {};
    } catch {
        saved = {};
    }
    const mq = window.matchMedia('(min-width: 1024px)');

    return {
        collapsed: !!saved.collapsed,
        closed: saved.closed || {},
        desktop: mq.matches,
        get gridClass() {
            return this.collapsed ? 'lg:grid-cols-[60px_minmax(0,1fr)]' : 'lg:grid-cols-[232px_minmax(0,1fr)]';
        },
        init() {
            mq.addEventListener('change', (e) => (this.desktop = e.matches));
            // Màn hình nhỏ: cuộn dải menu tới mục đang xem
            if (!this.desktop) {
                this.$nextTick(() => this.$el.querySelector('nav [aria-current]')?.scrollIntoView({ inline: 'center', block: 'nearest' }));
            }
        },
        save() {
            try {
                localStorage.setItem(storageKey, JSON.stringify({ collapsed: this.collapsed, closed: this.closed }));
            } catch {
                /* trình duyệt chặn lưu trữ: bỏ qua */
            }
        },
        toggle() {
            this.collapsed = !this.collapsed;
            this.save();
            // Nội dung đổi bề rộng (lưới widget, biểu đồ) → báo để vẽ lại
            this.$nextTick(() => window.dispatchEvent(new Event('resize')));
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
