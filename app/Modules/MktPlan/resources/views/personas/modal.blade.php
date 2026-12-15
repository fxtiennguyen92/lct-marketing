{{-- Nội dung popup persona trên trang Brief (nạp bằng fetch, gửi bằng fetch: không rời trang Brief). --}}
@php($typeLabel = \App\Modules\MktPlan\Support\BriefOptions::BUSINESS_TYPES[$type]['label'])
<form method="POST" action="{{ $persona->exists ? route('mktplan.personas.update', $persona) : route('mktplan.personas.store') }}"
      class="flex flex-col min-h-0 flex-1" data-leave-guard @submit.prevent="savePersona($event)">
    @csrf @if ($persona->exists) @method('PUT') @endif
    <input type="hidden" name="business_type" value="{{ $type }}">
    <div class="flex items-center gap-3 px-5 h-14 border-b border-line shrink-0">
        <h2 id="persona-title" class="font-semibold truncate">{{ $persona->exists ? 'Persona: '.$persona->name : 'Thêm persona' }}</h2>
        <span class="badge shrink-0">{{ $typeLabel }}</span>
        <button type="button" class="btn btn-ghost btn-icon ml-auto" @click="closePersona()" aria-label="Đóng"><i class="ti ti-x"></i></button>
    </div>
    <div class="overflow-y-auto px-5 py-5 flex-1 min-h-0">
        <p class="text-[13px] text-ink-2 mb-4">Ô có dấu * là ý chính, cần có để brief đủ thông tin.
            @if ($typeMismatch) <span class="text-warning">Câu hỏi đang theo loại hình đã lưu ({{ $typeLabel }}). Lưu brief trước nếu muốn đổi loại hình.</span>@endif
        </p>
        <div x-show="personaErrors.length" x-cloak class="mb-4 flex items-start gap-2 rounded-md px-3 py-2.5 text-[13px] bg-danger-soft" role="alert">
            <i class="ti ti-alert-circle mt-0.5 text-danger"></i><div><template x-for="e in personaErrors"><div x-text="e"></div></template></div>
        </div>
        @include('mktplan::personas._fields', ['compact' => true])
    </div>
    <div class="flex items-center gap-2 px-5 py-3 border-t border-line shrink-0">
        @if ($persona->exists)
            <button type="button" class="btn btn-ghost btn-danger" @click="deletePersona(@js(route('mktplan.personas.destroy', $persona)), @js($persona->name))"><i class="ti ti-trash"></i>Xoá</button>
        @endif
        <button type="button" class="btn btn-ghost ml-auto" @click="closePersona()">Huỷ</button>
        <button class="btn btn-primary" :disabled="personaSaving">
            <i class="ti" :class="personaSaving ? 'ti-loader-2 animate-spin' : 'ti-device-floppy'"></i>{{ $persona->exists ? 'Lưu persona' : 'Thêm persona' }}
        </button>
    </div>
</form>
