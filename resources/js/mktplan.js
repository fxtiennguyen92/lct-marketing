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
    const el = event.target;
    if (!(el instanceof Element)) return;
    // Ô gắn với form khác bằng thuộc tính form="…" thì tính cho form đó
    const form = el.form instanceof HTMLFormElement ? el.form : el.closest('form');
    if (form && form.matches(GUARD)) form.dataset.dirty = '1';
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

const csrf = () => document.querySelector('meta[name=csrf-token]')?.content || '';

/** Đặt giá trị cho một ô và báo sự kiện để Alpine (x-model) và cảnh báo rời trang nhận biết. */
const setField = (el, value) => {
    el.value = value;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
};

export const mktBrief = () => ({
    suggesting: false,
    suggestInfo: '',
    suggestedPersonas: [],
    suggestedType: '',
    inviting: false,
    inviteUrl: '',

    briefForm() {
        return document.getElementById('brief-form');
    },

    /** AI điền sẵn: chỉ điền vào ô đang trống, không lưu. */
    async suggest(url) {
        if (this.suggesting) return;
        const form = this.briefForm();
        const body = new FormData();
        body.append('_token', csrf());
        body.append('business_type', this.currentType());
        for (const k of ['website_url', 'blog_url']) {
            const v = form?.elements[k]?.value?.trim();
            if (v) body.append(k, v);
        }
        this.suggesting = true;
        this.suggestInfo = '';
        try {
            const res = await fetch(url, { method: 'POST', body, headers: ajaxHeaders });
            const json = await res.json().catch(() => null);
            if (!res.ok) {
                window.toast(errorList(json)[0], 'error');
                return;
            }
            const filled = this.applySuggestion(json);
            this.suggestedPersonas = json.personas || [];
            this.suggestedType = json.business_type || '';
            this.suggestInfo = `Đã điền ${filled} ô còn trống. Nguồn: ${(json.sources || []).join(', ')}.`
                + (json.warnings?.length ? ` Lưu ý: ${json.warnings.join(' ')}` : '');
            window.toast(filled ? `AI đã điền ${filled} ô. Xem lại rồi bấm "Lưu brief".` : 'Các ô đã có nội dung, AI không ghi đè.', filled ? 'success' : 'info');
        } catch {
            window.toast('Không gọi được AI. Kiểm tra kết nối mạng rồi thử lại.', 'error');
        } finally {
            this.suggesting = false;
        }
    },

    applySuggestion(json) {
        const form = this.briefForm();
        if (!form) return 0;
        let n = 0;
        for (const [key, value] of Object.entries(json.fields || {})) {
            if (!value) continue;
            if (key === 'primary_cta') {
                const radios = [...form.querySelectorAll('input[name=primary_cta]')];
                const target = radios.find((r) => r.value === value);
                if (target && !radios.some((r) => r.checked)) {
                    target.checked = true;
                    target.dataset.was = '1';
                    target.dispatchEvent(new Event('change', { bubbles: true }));
                    n++;
                }
                continue;
            }
            const el = form.elements[key];
            if (el && 'value' in el && !el.value.trim()) {
                setField(el, value);
                n++;
            }
        }
        // Giọng thương hiệu: chỉ điền khi chưa chọn cách xưng hô (tức là chưa thiết lập)
        const pronoun = form.elements['voice[pronoun]'];
        if (json.voice && pronoun && !pronoun.value.trim()) {
            for (const [axis, v] of Object.entries(json.voice)) {
                const el = form.elements[`voice[${axis}]`];
                if (el) setField(el, v);
            }
            n++;
        }
        if (json.pillars?.length) {
            const before = [...form.querySelectorAll('input[name^=pillars][name$="[name]"]')].some((i) => i.value.trim());
            if (!before) {
                window.dispatchEvent(new CustomEvent('mkt-fill-pillars', { detail: json.pillars }));
                n++;
            }
        }
        return n;
    },

    async addSuggestedPersona(index, url) {
        const p = this.suggestedPersonas[index];
        if (!p) return;
        const body = new FormData();
        body.append('_token', csrf());
        body.append('business_type', this.suggestedType || this.currentType());
        body.append('name', p.name);
        for (const [k, v] of Object.entries(p.data || {})) {
            if (Array.isArray(v)) v.forEach((x) => body.append(`data[${k}][]`, x));
            else body.append(`data[${k}]`, v);
        }
        const res = await fetch(url, { method: 'POST', body, headers: ajaxHeaders });
        const json = await res.json().catch(() => null);
        if (!res.ok) {
            window.toast(errorList(json)[0], 'error');
            return;
        }
        this.applyResult(json);
        this.suggestedPersonas.splice(index, 1);
    },

    async createInvite(url) {
        if (this.inviting) return;
        this.inviting = true;
        try {
            const body = new FormData();
            body.append('_token', csrf());
            const res = await fetch(url, { method: 'POST', body, headers: ajaxHeaders });
            const json = await res.json().catch(() => null);
            if (!res.ok) {
                window.toast(errorList(json)[0], 'error');
                return;
            }
            this.inviteUrl = json.url;
            window.toast(`${json.message} Hạn dùng đến ${json.expires}.`);
        } finally {
            this.inviting = false;
        }
    },

    /** Chèn câu trả lời của khách vào cuối các ô tương ứng (chưa lưu), rồi đánh dấu link đã chèn. */
    insertAnswers(answers, mapping, mergedUrl) {
        const form = this.briefForm();
        let n = 0;
        for (const [key, field] of Object.entries(mapping)) {
            const text = (answers?.[key] || '').trim();
            const el = field ? form?.elements[field] : null;
            if (!text || !el) continue;
            if (el.value.includes(text)) continue;
            setField(el, el.value.trim() ? `${el.value.trim()}\n${text}` : text);
            n++;
        }
        const body = new FormData();
        body.append('_token', csrf());
        fetch(mergedUrl, { method: 'POST', body, headers: ajaxHeaders }).catch(() => {});
        window.toast(n ? `Đã chèn ${n} câu trả lời vào brief. Bấm "Lưu brief" để lưu.` : 'Các câu trả lời đã có trong brief.', n ? 'success' : 'info');
    },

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
        body.append('_token', csrf());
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

/** Gửi POST bằng fetch (CSRF + Accept JSON). Trả về [ok, json]. */
export const postJson = async (url, data = {}) => {
    const body = new FormData();
    body.append('_token', csrf());
    for (const [k, v] of Object.entries(data)) {
        if (v === null || v === undefined) continue;
        if (Array.isArray(v)) v.forEach((x) => body.append(`${k}[]`, x));
        else body.append(k, v);
    }
    const res = await fetch(url, { method: 'POST', body, headers: ajaxHeaders });
    const json = await res.json().catch(() => null);
    return [res.ok, json, res.status];
};

/** Tạo kế hoạch bằng AI: chạy lần lượt các bước còn thiếu, xong thì tải lại trang. */
export const mktGenerate = (steps, autostart) => ({
    steps,
    running: null,
    error: '',
    init() {
        if (autostart) this.run();
    },
    async run() {
        if (this.running) return;
        this.error = '';
        for (const s of this.steps) {
            if (s.done) continue;
            this.running = s.key;
            let ok, json;
            try {
                [ok, json] = await postJson(s.url);
            } catch {
                ok = false;
                json = { message: 'Mất kết nối mạng.' };
            }
            if (!ok) {
                this.error = `${s.label}: ${errorList(json)[0]}`;
                this.running = null;
                return;
            }
            s.done = true;
        }
        this.running = null;
        const url = new URL(location.href);
        url.searchParams.delete('generate');
        location.href = url.toString();
    },
});

/**
 * Trang Lịch nội dung: tạo lịch tháng (rải bài + chủ đề) rồi viết nháp theo lô đến khi hết; popup từng bài
 * (sửa, viết lại bằng AI, khôi phục phiên bản, xoá, góp ý, duyệt). Có thay đổi trong popup thì tải lại trang khi đóng.
 */
export const mktCalendar = (urls) => ({
    busy: false,
    progress: '',
    error: '',
    postOpen: false,
    postHtml: '',
    postUrl: '',
    changed: false,

    async buildMonth(replace) {
        if (this.busy) return;
        if (replace && !confirm('Tạo lại lịch tháng này? Các bài hiện có của tháng (kể cả nháp đã viết) sẽ bị thay.')) return;
        this.busy = true;
        this.error = '';
        this.progress = 'Đang xếp lịch và đặt chủ đề cho cả tháng…';
        try {
            const [ok, json] = await postJson(urls.build, { month: urls.month });
            if (!ok) throw new Error(errorList(json)[0]);
            await this.draftLoop(json.remaining, json.remaining);
            location.reload();
        } catch (e) {
            this.error = e.message || 'Có lỗi xảy ra.';
            this.progress = '';
            this.busy = false;
        }
    },

    async draftAll() {
        if (this.busy) return;
        this.busy = true;
        this.error = '';
        try {
            await this.draftLoop(null, null);
            location.reload();
        } catch (e) {
            this.error = `${e.message || 'Có lỗi xảy ra.'} Các bài đã viết vẫn được lưu, bấm "Viết nháp" để chạy tiếp.`;
            this.progress = '';
            this.busy = false;
        }
    },

    async draftLoop(remaining, total) {
        for (let guard = 0; guard < 200; guard++) {
            if (remaining === 0) return;
            this.progress = total ? `Đang viết nháp… còn ${remaining}/${total} bài` : 'Đang viết nháp…';
            const [ok, json] = await postJson(urls.draft, { month: urls.month });
            if (!ok) throw new Error(errorList(json)[0]);
            remaining = json.remaining;
            total ??= remaining;
        }
    },

    async open(url) {
        this.postUrl = url;
        try {
            const res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
            if (!res.ok) throw new Error();
            this.postHtml = await res.text();
            this.postOpen = true;
        } catch {
            window.toast('Không mở được bài. Thử tải lại trang.', 'error');
        }
    },

    async refresh() {
        const res = await fetch(this.postUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
        if (res.ok) this.postHtml = await res.text();
    },

    close(force = false) {
        const panel = document.getElementById('post-panel');
        if (!force && panel && isDirty(panel) && !confirm('Bài có thay đổi chưa lưu. Đóng và bỏ các thay đổi này?')) return;
        this.postOpen = false;
        setTimeout(() => {
            if (!this.postOpen) this.postHtml = '';
        }, 200);
        if (this.changed) location.reload();
    },

    async save(event) {
        const form = event.target;
        this.busy = true;
        try {
            const res = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: ajaxHeaders });
            const json = await res.json().catch(() => null);
            if (!res.ok) {
                window.toast(errorList(json).join(' '), 'error');
                return;
            }
            delete form.dataset.dirty;
            this.changed = true;
            window.toast(json.message || 'Đã lưu.');
            await this.refresh();
        } finally {
            this.busy = false;
        }
    },

    async rewrite(url, note) {
        const form = document.getElementById('post-form');
        if (form && isDirty(form.parentElement) && !confirm('Nội dung đang sửa chưa lưu sẽ bị thay bằng bản AI viết lại. Tiếp tục?')) return;
        this.busy = true;
        try {
            const [ok, json] = await postJson(url, { note });
            if (!ok) {
                window.toast(errorList(json)[0], 'error');
                return;
            }
            this.changed = true;
            window.toast(json.message);
            await this.refresh();
        } catch {
            window.toast('Không gọi được AI. Thử lại sau.', 'error');
        } finally {
            this.busy = false;
        }
    },

    async restore(url) {
        if (!confirm('Khôi phục phiên bản này? Bản hiện tại vẫn được giữ trong danh sách phiên bản.')) return;
        await this.postAction(url, {});
    },

    async destroy(url) {
        if (!confirm('Xoá bài này khỏi lịch?')) return;
        const [ok, json] = await postJson(url, { _method: 'DELETE' });
        if (!ok) {
            window.toast(errorList(json)[0], 'error');
            return;
        }
        this.changed = true;
        this.close(true);
    },

    /** Gửi một thao tác (góp ý, duyệt, đã xử lý, khôi phục) rồi vẽ lại popup. */
    async postAction(url, data) {
        const [ok, json] = await postJson(url, data);
        if (!ok) {
            window.toast(errorList(json).join(' '), 'error');
            return;
        }
        this.changed = true;
        if (json?.message) window.toast(json.message);
        await this.refresh();
    },
});
