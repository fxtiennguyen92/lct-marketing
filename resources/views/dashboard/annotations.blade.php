{{-- Ghi chú sự kiện: hiện thành đường dọc trên các biểu đồ theo ngày --}}
<div x-data="{
        open: false, items: [], date: new Date().toISOString().slice(0, 10), label: '', error: '',
        async load() {
            const r = await fetch('{{ route('annotations.index') }}', { headers: { Accept: 'application/json' } });
            this.items = await r.json();
        },
        async save() {
            if (!this.label.trim()) { this.error = 'Nhập nội dung ghi chú.'; return; }
            this.error = '';
            const r = await fetch('{{ route('annotations.store') }}', {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify({ date: this.date, label: this.label }),
            });
            if (!r.ok) { this.error = 'Không lưu được ghi chú.'; return; }
            this.label = '';
            await this.load();
            reloadAll();
        },
        async remove(id) {
            await fetch('{{ url('annotations') }}/' + id, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } });
            await this.load();
            reloadAll();
        },
    }" @open-annotations.window="open = true; load()">
    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center sm:p-6" @keydown.escape.window="open = false" role="dialog" aria-modal="true" aria-labelledby="ann-title">
        <div class="absolute inset-0 bg-black/40" @click="open = false"></div>
        <div class="relative card w-full sm:max-w-md max-h-[85vh] flex flex-col rounded-b-none sm:rounded-lg shadow-2xl" x-show="open" x-transition>
            <div class="flex items-center px-5 h-14 border-b border-line shrink-0">
                <h2 id="ann-title" class="font-semibold">Ghi chú sự kiện</h2>
                <button type="button" class="btn btn-ghost btn-icon ml-auto" @click="open = false" aria-label="Đóng"><i class="ti ti-x"></i></button>
            </div>
            <div class="p-5 border-b border-line">
                <p class="text-[13px] text-ink-2 mb-3">Đánh dấu các mốc như ra mắt website, chạy chiến dịch… để giải thích các điểm gãy trên biểu đồ.</p>
                <form class="flex gap-2" @submit.prevent="save()">
                    <input type="date" class="input w-[140px]" x-model="date" required aria-label="Ngày">
                    <input type="text" class="input" x-model="label" maxlength="120" placeholder="Chạy campaign Black Friday" aria-label="Nội dung" @input="error = ''">
                    <button class="btn btn-primary shrink-0">Thêm</button>
                </form>
                <p class="text-xs text-danger mt-1.5" x-show="error" x-text="error"></p>
            </div>
            <ul class="overflow-auto p-2">
                <template x-for="a in items" :key="a.id">
                    <li class="flex items-center gap-3 px-3 py-2 rounded-md hover:bg-surface-2">
                        <span class="text-xs text-ink-3 num w-20" x-text="a.date.slice(0,10).split('-').reverse().join('/')"></span>
                        <span class="text-[13px] flex-1" x-text="a.label"></span>
                        <button type="button" class="btn btn-ghost btn-icon btn-sm" @click="remove(a.id)" aria-label="Xoá"><i class="ti ti-trash"></i></button>
                    </li>
                </template>
                <li x-show="!items.length" class="px-3 py-6 text-center text-[13px] text-ink-3">Chưa có ghi chú nào.</li>
            </ul>
        </div>
    </div>
</div>
