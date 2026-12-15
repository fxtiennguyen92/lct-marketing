{{--
    Các trường của persona (dùng chung cho trang riêng và popup trên trang Brief).
    Tham số: $brief, $type (b2b|b2c), $groups, $data, $targeting, $persona, $compact (popup: bỏ khung card)
--}}
@php($T = \App\Modules\MktPlan\Support\Targeting::class)
@php($compact = $compact ?? false)
@php($box = $compact ? 'pt-5 mt-5 border-t border-line' : 'card p-5')

<div class="{{ $compact ? '' : 'card p-5' }}">
    <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto] items-end">
        <div>
            <label class="label" for="p-name">Tên persona *</label>
            <input class="input" id="p-name" name="name" value="{{ old('name', $persona->name) }}" required maxlength="120"
                   placeholder="{{ $type === 'b2b' ? 'VD: Anh Minh, Giám đốc vận hành nhà máy' : 'VD: Chị Lan, mẹ bỉm sữa văn phòng' }}">
        </div>
        <label class="inline-flex items-center gap-2 text-[13px] h-9"><input type="checkbox" name="is_primary" value="1" @checked(old('is_primary', $persona->is_primary))> Persona chính</label>
    </div>
</div>

@foreach ($groups as $group)
    <section class="{{ $box }}">
        <h3 class="font-semibold text-[15px] mb-3">{{ $group['title'] }}</h3>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($group['fields'] as $key => $f)
                @php($wide = in_array($f['type'], ['textarea', 'chips'], true))
                @php($star = ($f['core'] ?? false) ? ' *' : '')
                <div class="{{ $wide ? 'sm:col-span-2' : '' }}">
                    @if (in_array($f['type'], ['chips', 'select'], true))
                        <span class="label">{{ $f['label'] }}{{ $star }}</span>
                        @include('mktplan::partials.chips', ['name' => "data[{$key}]", 'options' => $f['options'], 'selected' => $data[$key] ?? [], 'multiple' => $f['type'] === 'chips'])
                    @elseif ($f['type'] === 'textarea')
                        <label class="label" for="f-{{ $key }}">{{ $f['label'] }}{{ $star }}</label>
                        <textarea class="input min-h-[76px] py-2" id="f-{{ $key }}" name="data[{{ $key }}]" placeholder="{{ $f['placeholder'] ?? '' }}">{{ $data[$key] ?? '' }}</textarea>
                    @else
                        <label class="label" for="f-{{ $key }}">{{ $f['label'] }}{{ $star }}</label>
                        <input class="input" id="f-{{ $key }}" name="data[{{ $key }}]" value="{{ $data[$key] ?? '' }}" placeholder="{{ $f['placeholder'] ?? '' }}">
                    @endif
                </div>
            @endforeach
        </div>
    </section>
@endforeach

{{-- Target quảng cáo: gợi ý từ persona, sửa được --}}
@php($fb = $targeting['facebook'] ?? [])
@php($li = $targeting['linkedin'] ?? [])
<section class="{{ $box }}">
    <h3 class="font-semibold text-[15px]">Target quảng cáo</h3>
    <p class="text-[13px] text-ink-2 mb-4">
        @if ($persona->exists)
            Gợi ý tự động từ các câu trả lời ở trên. Sửa nếu cần; dùng khi lập ngân sách và chiến dịch quảng cáo.
        @else
            Để trống: sau khi lưu, hệ thống tự điền gợi ý từ các câu trả lời ở trên.
        @endif
    </p>

    @if ($brief->hasChannel('facebook') || ! $brief->hasChannel('linkedin'))
        <h4 class="text-[13px] font-semibold flex items-center gap-1.5 mb-2"><i class="ti ti-brand-facebook text-ink-3"></i>Facebook</h4>
        <div class="grid gap-4 sm:grid-cols-4">
            <div><label class="label" for="fb-min">Tuổi từ</label><input class="input" type="number" min="13" max="65" id="fb-min" name="targeting[facebook][age_min]" value="{{ $fb['age_min'] ?? '' }}"></div>
            <div><label class="label" for="fb-max">Đến</label><input class="input" type="number" min="13" max="65" id="fb-max" name="targeting[facebook][age_max]" value="{{ $fb['age_max'] ?? '' }}"></div>
            <div class="sm:col-span-2"><span class="label">Giới tính</span>@include('mktplan::partials.chips', ['name' => 'targeting[facebook][genders]', 'options' => $T::FB_GENDERS, 'selected' => $fb['genders'] ?? []])</div>
            <div class="sm:col-span-2"><label class="label" for="fb-loc">Khu vực</label><input class="input" id="fb-loc" name="targeting[facebook][locations]" value="{{ $fb['locations'] ?? '' }}"></div>
            <div class="sm:col-span-2"><label class="label" for="fb-int">Sở thích, hành vi</label><input class="input" id="fb-int" name="targeting[facebook][interests]" value="{{ $fb['interests'] ?? '' }}" placeholder="Cách nhau bằng dấu phẩy"></div>
        </div>
    @endif

    @if ($brief->hasChannel('linkedin'))
        <h4 class="text-[13px] font-semibold flex items-center gap-1.5 mt-5 mb-2"><i class="ti ti-brand-linkedin text-ink-3"></i>LinkedIn</h4>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="li-titles">Chức danh</label><input class="input" id="li-titles" name="targeting[linkedin][job_titles]" value="{{ $li['job_titles'] ?? '' }}"></div>
            <div><label class="label" for="li-ind">Ngành</label><input class="input" id="li-ind" name="targeting[linkedin][industries]" value="{{ $li['industries'] ?? '' }}"></div>
            <div class="sm:col-span-2"><span class="label">Cấp bậc</span>@include('mktplan::partials.chips', ['name' => 'targeting[linkedin][seniorities]', 'options' => $T::LI_SENIORITIES, 'selected' => $li['seniorities'] ?? []])</div>
            <div class="sm:col-span-2"><span class="label">Quy mô công ty</span>@include('mktplan::partials.chips', ['name' => 'targeting[linkedin][company_sizes]', 'options' => $T::LI_COMPANY_SIZES, 'selected' => $li['company_sizes'] ?? []])</div>
        </div>
    @endif
</section>
