{{-- Ô lọc theo một cột chữ (Kênh / Nghiệp vụ / Nhóm việc). "__none__" = ô trống trong file. --}}
<div><label class="label" for="f-{{ $field }}">{{ $label }}</label>
    <select class="select w-auto max-w-[220px]" id="f-{{ $field }}" name="{{ $field }}">
        <option value="">{{ $all }}</option>
        @foreach ($options[$field] as $o)<option @selected(($filters[$field] ?? '') === $o)>{{ $o }}</option>@endforeach
        <option value="__none__" @selected(($filters[$field] ?? '') === '__none__')>{{ \App\Modules\Progress\Support\Report::EMPTY[$field] }}</option>
    </select></div>
