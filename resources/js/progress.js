/**
 * Chọn cột cho Google Sheet tiến độ: mỗi sheet một tab, các sheet cùng tiêu đề dùng chung một cách chọn cột
 * (state theo mapping id). Lưu bằng AJAX: lỗi thì giữ nguyên các ô đã chọn.
 */
export function progressMapping(config) {
    const csrf = () => document.querySelector('meta[name=csrf-token]')?.content;
    const mappings = {};
    for (const [id, m] of Object.entries(config.mappings || {})) {
        mappings[id] = {
            map: { ...m.map },
            url: m.url,
            confirmed: m.confirmed,
            saving: false,
            ok: false,
            message: '',
            errors: {},
            warnings: (config.warnings || {})[id] || {},
        };
    }

    return {
        tab: config.tab,
        mappings,
        state(id) {
            return this.mappings[id];
        },
        async save(id) {
            const s = this.mappings[id];
            s.saving = true;
            s.message = '';
            try {
                const res = await fetch(s.url, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({ map: s.map }),
                });
                const json = await res.json().catch(() => ({}));
                s.ok = res.ok && json.ok;
                s.message = json.message || (res.ok ? 'Đã lưu.' : `Lỗi ${res.status}: chưa lưu.`);
                s.errors = json.errors || {};
                if (s.ok) {
                    s.confirmed = true;
                    s.warnings = json.warnings || {};
                }
            } catch (e) {
                s.ok = false;
                s.message = 'Không gửi được, kiểm tra kết nối mạng rồi thử lại. Các ô đã chọn vẫn được giữ.';
            } finally {
                s.saving = false;
            }
        },
    };
}
