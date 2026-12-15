{{-- Danh sách persona trên trang Brief (trả lại sau khi thêm/sửa/xoá trong popup). Tham số: $brief --}}
@php($O = \App\Modules\MktPlan\Support\BriefOptions::class)
<div class="flex items-center gap-3">
    <div>
        <h2 class="font-semibold text-[15px]">Persona khách hàng</h2>
        <p class="text-[13px] text-ink-2">1–{{ $O::MAX_PERSONAS }} chân dung khách hàng. Target quảng cáo được gợi ý tự động từ persona.</p>
    </div>
    @if ($brief->personas->count() < $O::MAX_PERSONAS)
        <button type="button" class="btn btn-sm ml-auto" @click="openPersona(@js(route('mktplan.personas.create')), true)" :disabled="personaLoading">
            <i class="ti" :class="personaLoading ? 'ti-loader-2 animate-spin' : 'ti-plus'"></i>Thêm persona
        </button>
    @endif
</div>
@if ($brief->personas->isEmpty())
    <p class="mt-4 rounded-md bg-surface-2 px-3 py-3 text-[13px] text-ink-2">Chưa có persona. Chọn loại hình B2B/B2C ở trên rồi bấm "Thêm persona", phần brief đang nhập vẫn được giữ nguyên.</p>
@else
    @php($core = \App\Modules\MktPlan\Support\PersonaFields::coreKeys($brief->business_type))
    <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($brief->personas as $p)
            @php($missing = count(array_diff($core, array_keys($p->data ?? []))))
            <button type="button" @click="openPersona(@js(route('mktplan.personas.edit', $p)))" class="text-left rounded-md border border-line p-3 hover:border-line-strong hover:bg-surface-2 block">
                <span class="flex items-center gap-2">
                    <i class="ti ti-user-circle text-lg text-ink-3"></i><span class="font-medium truncate">{{ $p->name }}</span>
                    @if ($p->is_primary)<span class="badge badge-accent ml-auto">Chính</span>@endif
                </span>
                <span class="block mt-1 text-xs {{ $missing ? 'text-warning' : 'text-ink-3' }}">{{ $missing ? "Còn thiếu {$missing} ý chính" : 'Đủ các ý chính' }}</span>
            </button>
        @endforeach
    </div>
@endif
