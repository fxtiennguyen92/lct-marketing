/**
 * Plan Marketing.
 *
 * 1. Cảnh báo rời trang: form có thuộc tính data-leave-guard, người dùng đã sửa mà chưa lưu
 *    → rời trang (bấm link, đóng tab, tải lại) thì trình duyệt hỏi xác nhận. Gửi form thì bỏ cảnh báo.
 *    Thay đổi bằng nút (thêm/xoá dòng) báo bằng $dispatch('input') từ trong form.
 * 2. mktBrief: trang Brief, thêm/sửa/xoá persona trong popup (nạp và gửi bằng fetch) nên không rời trang,
 *    phần brief đang nhập dở được giữ nguyên.
 */

const GUARD = 'form[data-leave-guard]';

const isDirty = (root = document) => [...root.querySelectorAll(`${GUARD}[data-dirty]`)].length > 0;

const markDirty = (event) => {
    const form = event.target instanceof Element ? event.target.closest(GUARD) : null;
    if (form) form.dataset.dirty = '1';
};
document.addEventListener('input', markDirty, true);
document.addEventListener('change', markDirty, true);

// Gửi form theo cách thường (chuyển trang) thì không hỏi nữa
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.matches(GUARD) && !event.defaultPrevented) delete form.dataset.dirty;
});

window.addEventListener('beforeunload', (event) => {
    if (!isDirty()) return;
    event.preventDefault();
    event.returnValue = ''; // trình duyệt hiện hộp thoại xác nhận của chính nó
});

const ajaxHeaders = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' };

const errorList = (json) => {
    if (json?.errors) return Object.values(json.errors).flat();
    return [json?.message || 'Có lỗi xảy ra, vui lòng thử lại.'];
};

export const mktBrief = () => ({
    personaOpen: false,
    personaHtml: '',
    personaLoading: false,
    personaSaving: false,
    personaErrors: [],

    /** Khung popup (nằm trong <body> do x-teleport). */
    panel() {
        return document.getElementById('persona-panel');
    },

    /** Loại hình B2B/B2C đang chọn trên form brief (có thể chưa lưu). */
    currentType() {
        return document.getElementById('brief-form')?.querySelector('input[name=business_type]:checked')?.value || '';
    },

    async openPersona(url, isNew = false) {
        if (this.personaLoading) return;
        this.personaLoading = true;
        try {
            const u = new URL(url, location.href);
            if (isNew && this.currentType()) u.searchParams.set('type', this.currentType());
            const res = await fetch(u, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
            if (!res.ok) {
                const json = await res.json().catch(() => null);
                window.toast(errorList(json)[0], 'error');
                return;
            }
            this.personaErrors = [];
            this.personaHtml = await res.text();
            this.personaOpen = true;
            this.$nextTick(() => this.panel()?.querySelector('input[name=name]')?.focus());
        } catch {
            window.toast('Không tải được persona. Kiểm tra kết nối mạng.', 'error');
        } finally {
            this.personaLoading = false;
        }
    },

    closePersona(force = false) {
        if (!force && isDirty(this.panel() || document.createElement('div')) && !confirm('Persona có thay đổi chưa lưu. Đóng và bỏ các thay đổi này?')) return;
        this.personaOpen = false;
        // Xoá nội dung sau hiệu ứng đóng, để form popup không còn tính là "chưa lưu"
        setTimeout(() => {
            if (!this.personaOpen) this.personaHtml = '';
        }, 200);
    },

    async savePersona(event) {
        if (this.personaSaving) return;
        const form = event.target;
        this.personaSaving = true;
        this.personaErrors = [];
        try {
            const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: ajaxHeaders });
            const json = await res.json().catch(() => null);
            if (!res.ok) {
                this.personaErrors = errorList(json);
                form.closest('.overflow-y-auto')?.scrollTo({ top: 0, behavior: 'smooth' });
                return;
            }
            this.applyResult(json);
            delete form.dataset.dirty;
            this.closePersona(true);
        } catch {
            this.personaErrors = ['Không lưu được. Kiểm tra kết nối mạng rồi thử lại.'];
        } finally {
            this.personaSaving = false;
        }
    },

    async deletePersona(url, name) {
        if (!confirm(`Xoá persona "${name}"?`)) return;
        const body = new FormData();
        body.append('_method', 'DELETE');
        body.append('_token', document.querySelector('meta[name=csrf-token]')?.content || '');
        try {
            const res = await fetch(url, { method: 'POST', body, headers: ajaxHeaders });
            const json = await res.json().catch(() => null);
            if (!res.ok) {
                window.toast(errorList(json)[0], 'error');
                return;
            }
            this.applyResult(json);
            this.closePersona(true);
        } catch {
            window.toast('Không xoá được. Kiểm tra kết nối mạng rồi thử lại.', 'error');
        }
    },

    /** Cập nhật danh sách persona và cột "Độ đầy đủ" mà không tải lại trang. */
    applyResult(json) {
        if (json.cards !== undefined) document.getElementById('personas').innerHTML = json.cards;
        if (json.completeness !== undefined) document.getElementById('brief-completeness').innerHTML = json.completeness;
        if (json.message) window.toast(json.message);
    },
});
