/**
 * Kéo để cuộn bảng: giữ chuột trái trên bảng (table.table) rồi kéo qua lại để cuộn ngang khung chứa bảng,
 * kéo lên xuống để cuộn dọc (khung chứa nếu nó cuộn dọc được, không thì cuộn cả trang).
 *
 * - Chỉ áp dụng cho bảng, chỉ với chuột (cảm ứng đã tự cuộn được).
 * - Bấm vào link, nút, ô nhập thì vẫn hoạt động bình thường, không kéo.
 * - Phải di chuyển quá vài px mới tính là kéo, nên bấm thường vào dòng vẫn mở được;
 *   đã kéo thì cú bấm khi thả chuột bị bỏ qua (không mở nhầm dòng).
 * - Dashboard đang ở chế độ chỉnh sửa (kéo thả widget) thì không kéo bảng.
 */
const THRESHOLD = 5;
const IGNORE = 'a, button, input, select, textarea, label, summary, [contenteditable], [data-no-drag-scroll]';

function scrollParent(el) {
    for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) {
        const style = getComputedStyle(node);
        const x = /(auto|scroll)/.test(style.overflowX) && node.scrollWidth > node.clientWidth;
        const y = /(auto|scroll)/.test(style.overflowY) && node.scrollHeight > node.clientHeight;
        if (x || y) return node;
    }
    return null;
}

let drag = null;

document.addEventListener('mousedown', (e) => {
    if (e.button !== 0 || e.target.closest(IGNORE)) return;
    const table = e.target.closest('table.table');
    if (!table) return;
    const grid = table.closest('.grid-stack');
    if (grid && !grid.classList.contains('grid-stack-static')) return;

    const box = scrollParent(table);
    drag = {
        box,
        x: e.clientX,
        y: e.clientY,
        left: box?.scrollLeft ?? 0,
        top: box?.scrollTop ?? 0,
        pageTop: window.scrollY,
        canY: !!box && box.scrollHeight > box.clientHeight,
        active: false,
    };
});

document.addEventListener('mousemove', (e) => {
    if (!drag) return;
    const dx = e.clientX - drag.x;
    const dy = e.clientY - drag.y;
    if (!drag.active) {
        if (Math.abs(dx) < THRESHOLD && Math.abs(dy) < THRESHOLD) return;
        drag.active = true;
        document.documentElement.classList.add('drag-scrolling');
        window.getSelection()?.removeAllRanges();
    }
    e.preventDefault();
    if (drag.box) drag.box.scrollLeft = drag.left - dx;
    if (drag.canY) drag.box.scrollTop = drag.top - dy;
    else window.scrollTo({ top: drag.pageTop - dy });
});

document.addEventListener('mouseup', () => {
    if (!drag) return;
    if (drag.active) {
        document.documentElement.classList.remove('drag-scrolling');
        // Bỏ cú bấm sinh ra ngay khi thả chuột sau khi kéo (không phải lúc nào cũng có, nên chỉ chặn trong chốc lát)
        const swallow = (ev) => {
            ev.stopPropagation();
            ev.preventDefault();
        };
        window.addEventListener('click', swallow, { capture: true, once: true });
        setTimeout(() => window.removeEventListener('click', swallow, { capture: true }), 80);
    }
    drag = null;
});
