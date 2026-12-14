/**
 * Check SEO: chạy lần lượt từng bước kiểm tra (mỗi bước một request để không vượt giới hạn thời gian PHP),
 * xong hết thì tải lại trang để hiện kết quả do server dựng.
 */
export function seoCheckRun({ steps, url }) {
    return {
        steps,
        current: null,
        error: '',

        async start() {
            for (const step of this.steps) {
                if (step.done) continue;
                this.current = step.key;
                const ok = await this.run(step);
                if (!ok) return;
                step.done = true;
            }
            this.current = null;
            window.location.reload();
        },

        async run(step, attempt = 0) {
            try {
                const res = await fetch(url.replace('__STEP__', step.key), {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                });
                // 409: một bước khác của lượt này đang chạy (vd mở hai tab) → chờ rồi thử lại
                if (res.status === 409 && attempt < 30) {
                    await new Promise((r) => setTimeout(r, 2000));
                    return this.run(step, attempt + 1);
                }
                if (!res.ok) {
                    let message = '';
                    try {
                        message = (await res.json()).message || '';
                    } catch (e) {}
                    throw new Error(message || (res.status === 429 ? 'Quá nhiều yêu cầu, vui lòng thử lại sau ít phút.' : `Lỗi máy chủ (${res.status}).`));
                }
                return true;
            } catch (e) {
                this.error = `Không chạy được "${step.label}": ${e.message}`;
                this.current = null;
                return false;
            }
        },
    };
}
