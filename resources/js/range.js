/**
 * Bộ lọc thời gian dùng chung cho dashboard và trang chi tiết widget.
 * Component dùng nó cần có this.range = { preset, compare, group, from, to } và hàm onRangeChange().
 */
export function rangeControls() {
    return {
        customOpen: false,
        customError: '',
        draft: { from: '', to: '' },
        popoverStyle: '',

        query() {
            const p = new URLSearchParams({ range: this.range.preset, compare: this.range.compare, group: this.range.group });
            if (this.range.preset === 'custom') {
                p.set('from', this.range.from);
                p.set('to', this.range.to);
            }
            return p.toString();
        },

        setPreset(preset) {
            this.range.preset = preset;
            // Mỗi khoảng có cách nhóm hợp lý mặc định; người dùng vẫn đổi được sau đó
            this.range.group = { '7d': 'day', '1m': 'day', '3m': 'week', '6m': 'week', '1y': 'month' }[preset] || this.range.group;
            this.applyRange();
        },

        setGroup(group) {
            this.range.group = group;
            this.applyRange();
        },

        rangeLabel() {
            const labels = { '7d': '7 ngày qua', '1m': '1 tháng qua', '3m': '3 tháng qua', '6m': '6 tháng qua', '1y': '1 năm qua' };
            const group = { day: 'theo ngày', week: 'theo tuần', month: 'theo tháng' }[this.range.group];
            return `${this.range.preset === 'custom' ? this.customLabel() : labels[this.range.preset] || ''} · ${group}`;
        },

        customLabel() {
            const f = (d) => d.split('-').reverse().join('/');
            return `${f(this.range.from)} – ${f(this.range.to)}`;
        },

        toggleCustom() {
            if (this.customOpen) {
                this.customOpen = false;
                return;
            }
            this.draft = { from: this.range.from, to: this.range.to };
            this.customError = '';
            // Popover đặt cố định theo vị trí nút để không bị thanh lọc (cuộn ngang) cắt mất
            const r = this.$refs.customBtn.getBoundingClientRect();
            const left = Math.max(8, Math.min(r.left, window.innerWidth - 298));
            this.popoverStyle = `position:fixed; top:${r.bottom + 6}px; left:${left}px`;
            this.customOpen = true;
        },

        applyCustom() {
            const { from, to } = this.draft;
            if (!from || !to) {
                this.customError = 'Chọn đủ ngày bắt đầu và ngày kết thúc.';
                return;
            }
            if (from > to) {
                this.customError = 'Ngày bắt đầu phải trước ngày kết thúc.';
                return;
            }
            const days = (new Date(to) - new Date(from)) / 86400000 + 1;
            if (days > 731) {
                this.customError = 'Chọn tối đa 2 năm.';
                return;
            }
            this.range.preset = 'custom';
            this.range.from = from;
            this.range.to = to;
            this.range.group = days <= 62 ? 'day' : days <= 200 ? 'week' : 'month';
            this.customOpen = false;
            this.applyRange();
        },

        applyRange() {
            const query = this.query();
            history.replaceState(null, '', `?${query}`);
            // Menu Dashboard / Dashboard theo kênh giữ nguyên khoảng thời gian đang xem
            document.querySelectorAll('a[data-keep-range]').forEach((a) => {
                const url = new URL(a.href, window.location.origin);
                url.search = query;
                a.href = url.toString();
            });
            this.onRangeChange();
        },

        /* ---------- Xuất ---------- */
    };
}
