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
            // Mở rộng: pill 168 + 2 × 16. Thu gọn: pill tròn 40 + 2 × 16.
            return (this.collapsed ? 'lg:grid-cols-[72px_minmax(0,1fr)]' : 'lg:grid-cols-[200px_minmax(0,1fr)]') + ' side-nav-grid';
        },
        init() {
            mq.addEventListener('change', (e) => (this.desktop = e.matches));
            const aside = this.$el.querySelector('[data-side-nav]');
            if (aside) notchShape(aside, mq);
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
            // Nội dung đổi bề rộng (lưới widget, biểu đồ) → báo để vẽ lại khi cột menu co giãn xong (0,32s)
            setTimeout(() => window.dispatchEvent(new Event('resize')), 340);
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

const CORNER = 16; // bo góc khối menu
const FLARE = 12; // bo cong ở hai chỗ hốc gặp mép phải
const GAP = 6; // khoảng hở giữa pill và thành hốc

/**
 * Vẽ nền khối menu thành một hình SVG: chữ nhật bo góc, khoét một hốc từ mép phải vào quanh mục đang xem.
 * Thành trái của hốc là nửa hình tròn đồng tâm với đầu pill (bán kính = nửa chiều cao pill + GAP).
 * Vẽ lại khi khối đổi kích thước (thu gọn, mở nhóm, đổi cỡ cửa sổ), khi cuộn trong menu và khi font tải xong.
 * Mục đang xem bị cuộn khuất (hoặc quá sát mép trên/dưới) thì chỉ vẽ khối, không có hốc.
 */
function notchShape(aside, mq) {
    const svg = aside.querySelector('.side-nav-shape');
    const path = svg?.querySelector('path');
    const scroller = aside.querySelector('.side-nav-scroll');
    if (!path || !scroller) return;

    let frame = 0;
    const draw = () => {
        frame = 0;
        if (!mq.matches) return;
        const box = aside.getBoundingClientRect();
        const W = box.width;
        const H = box.height;
        if (!W || !H) return;
        svg.setAttribute('viewBox', `0 0 ${W} ${H}`);

        // Nét viền 1px: lùi vào nửa điểm ảnh để nét sắc
        const x0 = 0.5;
        const y0 = 0.5;
        const x1 = W - 0.5;
        const y1 = H - 0.5;
        const R = CORNER;
        const r = FLARE;

        const active = [...aside.querySelectorAll('[aria-current="page"]')].find((el) => el.offsetParent !== null);
        let notch = '';
        if (active) {
            const a = active.getBoundingClientRect();
            const left = a.left - box.left - GAP;
            const top = a.top - box.top - GAP;
            const bottom = a.bottom - box.top + GAP;
            const q = (bottom - top) / 2;
            const fits = top - r >= y0 + R && bottom + r <= y1 - R && x1 - r > left + q;
            if (fits) {
                notch =
                    `V${top - r} A${r},${r} 0 0 1 ${x1 - r},${top} ` +
                    `H${left + q} A${q},${q} 0 0 0 ${left + q},${bottom} ` +
                    `H${x1 - r} A${r},${r} 0 0 1 ${x1},${bottom + r} `;
            }
        }

        path.setAttribute(
            'd',
            `M${x0 + R},${y0} H${x1 - R} A${R},${R} 0 0 1 ${x1},${y0 + R} ` +
                notch +
                `V${y1 - R} A${R},${R} 0 0 1 ${x1 - R},${y1} H${x0 + R} A${R},${R} 0 0 1 ${x0},${y1 - R} ` +
                `V${y0 + R} A${R},${R} 0 0 1 ${x0 + R},${y0} Z`,
        );
        aside.classList.add('is-shaped');
    };
    const schedule = () => {
        if (!frame) frame = requestAnimationFrame(draw);
    };

    const ro = new ResizeObserver(schedule);
    ro.observe(aside);
    ro.observe(scroller.firstElementChild ?? scroller);
    scroller.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    mq.addEventListener('change', schedule);
    document.fonts?.ready.then(schedule);
    schedule();
}
