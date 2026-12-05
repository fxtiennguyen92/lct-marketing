// Định dạng số theo kiểu Việt Nam: 12.874 ; 8,2%
const nf0 = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 });
const nf1 = new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
const nf2 = new Intl.NumberFormat('vi-VN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const nfc = new Intl.NumberFormat('vi-VN', { notation: 'compact', maximumFractionDigits: 1 });

export function fmt(value, format = 'number') {
    if (value === null || value === undefined || Number.isNaN(value)) return '—';
    const v = Number(value);
    switch (format) {
        case 'percent':
            return nf1.format(v * 100) + '%';
        case 'position':
        case 'decimal':
            return nf1.format(v);
        case 'signed':
            return (v > 0 ? '+' : '') + nf0.format(v);
        case 'signed_decimal':
            return (v > 0 ? '+' : '') + nf1.format(v);
        case 'money':
            // Tiền theo đơn vị của tài khoản: số nhỏ (USD…) giữ 2 số lẻ, số lớn (VND…) làm tròn
            return Math.abs(v) < 100 ? nf2.format(v) : nf0.format(v);
        case 'compact':
            return Math.abs(v) >= 10000 ? nfc.format(v) : nf0.format(v);
        case 'duration': {
            const m = Math.floor(v / 60);
            const s = Math.round(v % 60);
            return m ? `${m}p ${s}s` : `${s}s`;
        }
        case 'path':
            return String(value);
        default:
            return nf0.format(v);
    }
}

export function fmtAxis(value, format = 'number') {
    if (format === 'percent') return nf0.format(value * 100) + '%';
    if (format === 'position') return nf0.format(value);
    return Math.abs(value) >= 1000 ? nfc.format(value) : nf0.format(value);
}

export function fmtDelta(delta, unit = '%') {
    if (delta === null || delta === undefined) return '';
    const sign = delta > 0 ? '+' : delta < 0 ? '−' : '';
    return sign + nf1.format(Math.abs(delta)) + (unit === 'pt' ? ' điểm' : '%');
}

export function shortDate(iso, granularity = 'day') {
    const [y, m, d] = iso.split('-');
    return granularity === 'month' ? `${m}/${y}` : `${d}/${m}`;
}

/** Nhãn của một điểm trên biểu đồ theo cách nhóm: ngày, tuần (từ thứ Hai) hoặc tháng. */
export function periodLabel(iso, granularity = 'day') {
    const [y, m, d] = iso.split('-');
    if (granularity === 'month') return `Tháng ${+m}/${y}`;
    if (granularity === 'week') {
        const end = new Date(+y, +m - 1, +d + 6);
        return `Tuần ${d}/${m} – ${String(end.getDate()).padStart(2, '0')}/${String(end.getMonth() + 1).padStart(2, '0')}/${end.getFullYear()}`;
    }
    return longDate(iso);
}

export function longDate(iso) {
    const [y, m, d] = iso.split('-');
    const dow = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'][new Date(+y, +m - 1, +d).getDay()];
    return `${dow}, ${d}/${m}/${y}`;
}

export function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

/** Số đếm lên khi xuất hiện. Tôn trọng prefers-reduced-motion. */
export function countUp(el, to, format, duration = 650) {
    if (to === null || to === undefined) {
        el.textContent = '—';
        return;
    }
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
        el.textContent = fmt(to, format);
        return;
    }
    const start = performance.now();
    const isRatio = format === 'percent' || format === 'position' || format === 'decimal' || format === 'money';
    const step = (now) => {
        const t = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - t, 3);
        const v = to * eased;
        el.textContent = fmt(isRatio ? v : Math.round(v), format);
        if (t < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}
