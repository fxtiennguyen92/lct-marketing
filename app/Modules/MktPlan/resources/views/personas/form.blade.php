@extends('layouts.company', ['title' => ($persona->exists ? $persona->name : 'Thêm persona').' · Plan Marketing'])
@section('page')
@php($typeLabel = \App\Modules\MktPlan\Support\BriefOptions::BUSINESS_TYPES[$type]['label'])
@include('mktplan::partials.header', ['heading' => $persona->exists ? 'Persona: '.$persona->name : 'Thêm persona', 'sub' => "Câu hỏi cho khách hàng {$typeLabel}. Ô có dấu * là ý chính, cần có để brief đủ thông tin."])

<a href="{{ route('mktplan.brief.edit') }}#personas" class="inline-flex items-center gap-1 text-[13px] text-ink-2 hover:text-ink mb-3"><i class="ti ti-arrow-left"></i>Brief &amp; persona</a>

<form method="POST" action="{{ $persona->exists ? route('mktplan.personas.update', $persona) : route('mktplan.personas.store') }}" class="space-y-5 max-w-4xl" x-data="busyForm" @submit="submit" data-leave-guard>
    @csrf @if ($persona->exists) @method('PUT') @endif
    <input type="hidden" name="business_type" value="{{ $type }}">
    @include('mktplan::personas._fields')
    <div class="flex items-center gap-2">
        <x-submit-button><i class="ti ti-device-floppy"></i>{{ $persona->exists ? 'Lưu persona' : 'Thêm persona' }}</x-submit-button>
        <a href="{{ route('mktplan.brief.edit') }}#personas" class="btn btn-ghost">Huỷ</a>
    </div>
</form>

@if ($persona->exists)
    <form method="POST" action="{{ route('mktplan.personas.destroy', $persona) }}" class="mt-6 max-w-4xl" onsubmit="return confirm('Xoá persona {{ addslashes($persona->name) }}?')">
        @csrf @method('DELETE')
        <button class="btn btn-ghost btn-danger"><i class="ti ti-trash"></i>Xoá persona</button>
    </form>
@endif
@endsection
