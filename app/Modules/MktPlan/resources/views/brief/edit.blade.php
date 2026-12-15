@extends('layouts.company', ['title' => 'Brief & persona · Plan Marketing'])
@section('page')
@php($O = \App\Modules\MktPlan\Support\BriefOptions::class)
@include('mktplan::partials.header', ['heading' => 'Brief & persona', 'sub' => 'Phần lớn là chọn nhanh. Điền càng đủ, kế hoạch và bài nháp AI tạo ra càng sát với doanh nghiệp.'])

<div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_320px] items-start">
<form method="POST" action="{{ route('mktplan.brief.update') }}" class="space-y-5 min-w-0" x-data="busyForm" @submit="submit">
    @csrf @method('PUT')

    {{-- 1. Loại hình + kênh --}}
    <section class="card p-5" id="channels">
        <h2 class="font-semibold text-[15px]">Loại hình và kênh</h2>
        <p class="text-[13px] text-ink-2 mb-4">Loại hình quyết định câu hỏi của persona và khung nội dung (LinkedIn quan trọng hơn với B2B).</p>
        <div class="grid sm:grid-cols-2 gap-3 max-w-xl">
            @foreach ($O::BUSINESS_TYPES as $key => $t)
                <label class="cursor-pointer">
                    <input type="radio" name="business_type" value="{{ $key }}" class="peer sr-only" @checked(old('business_type', $brief->business_type) === $key)>
                    <span class="block rounded-md border border-line p-3 peer-checked:border-accent peer-checked:bg-accent-soft peer-focus-visible:ring-2 peer-focus-visible:ring-accent">
                        <span class="font-medium">{{ $t['label'] }}</span><span class="block text-xs text-ink-2">{{ $t['hint'] }}</span>
                    </span>
                </label>
            @endforeach
        </div>
        @if ($brief->personas->isNotEmpty())
            <p class="help">Đổi loại hình thì các persona đã có cần nhập lại theo câu hỏi mới.</p>
        @endif

        @php($channels = old('channels', $brief->channels ?? []))
        <div class="mt-5" x-data="{ ch: @js($channels) }">
            <span class="label">Kênh trong kế hoạch</span>
            <div class="flex flex-wrap gap-1.5">
                @foreach ($O::CHANNELS as $key => $ch)
                    <label class="cursor-pointer">
                        <input type="checkbox" name="channels[]" value="{{ $key }}" x-model="ch" class="peer sr-only">
                        <span class="inline-flex items-center gap-1.5 h-8 px-3 rounded-full border border-line text-[13px] text-ink-2 bg-surface hover:border-line-strong peer-checked:border-accent peer-checked:bg-accent-soft peer-checked:text-accent peer-focus-visible:ring-2 peer-focus-visible:ring-accent"><i class="ti {{ $ch['icon'] }}"></i>{{ $ch['label'] }}</span>
                    </label>
                @endforeach
            </div>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="website_url">Website</label><input class="input" type="url" id="website_url" name="website_url" value="{{ old('website_url', $brief->website_url) }}" placeholder="https://"></div>
                <div x-show="ch.includes('facebook')"><label class="label" for="facebook_url">Fanpage Facebook</label><input class="input" type="url" id="facebook_url" name="facebook_url" value="{{ old('facebook_url', $brief->facebook_url) }}" placeholder="https://facebook.com/…"></div>
                <div x-show="ch.includes('linkedin')" x-cloak><label class="label" for="linkedin_url">Trang công ty LinkedIn</label><input class="input" type="url" id="linkedin_url" name="linkedin_url" value="{{ old('linkedin_url', $brief->linkedin_url) }}" placeholder="https://linkedin.com/company/…"></div>
                <div x-show="ch.includes('blog')" x-cloak><label class="label" for="blog_url">Trang blog</label><input class="input" type="url" id="blog_url" name="blog_url" value="{{ old('blog_url', $brief->blog_url) }}" placeholder="https://…/blog"></div>
            </div>
        </div>
    </section>

    {{-- 2. Doanh nghiệp --}}
    <section class="card p-5" id="business">
        <h2 class="font-semibold text-[15px]">Doanh nghiệp</h2>
        <p class="text-[13px] text-ink-2 mb-4">Nền cho phần "Tình hình" của kế hoạch và cho mọi bài nháp.</p>
        <div class="grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="industry">Ngành</label><input class="input" id="industry" name="industry" value="{{ old('industry', $brief->industry) }}" placeholder="VD: nha khoa, phần mềm kế toán, nội thất"></div>
            <div><label class="label" for="region">Khu vực phục vụ</label><input class="input" id="region" name="region" value="{{ old('region', $brief->region) }}" placeholder="VD: TP.HCM, toàn quốc"></div>
            <div class="sm:col-span-2"><label class="label" for="products">Sản phẩm / dịch vụ chính</label><textarea class="input min-h-[76px] py-2" id="products" name="products" placeholder="Mỗi dòng một sản phẩm/dịch vụ, kèm mức giá nếu muốn">{{ old('products', $brief->products) }}</textarea></div>
            <div class="sm:col-span-2"><label class="label" for="usp">Điểm khác biệt (USP), vì sao khách chọn bạn</label><textarea class="input min-h-[76px] py-2" id="usp" name="usp" placeholder="Mỗi dòng một ý">{{ old('usp', $brief->usp) }}</textarea></div>
            <div><label class="label" for="seasons">Mùa cao điểm, sự kiện quan trọng</label><textarea class="input min-h-[60px] py-2" id="seasons" name="seasons" placeholder="VD: Tết, 8/3, mùa tựu trường">{{ old('seasons', $brief->seasons) }}</textarea></div>
            <div><label class="label" for="offers">Ưu đãi đang có hoặc sắp có</label><textarea class="input min-h-[60px] py-2" id="offers" name="offers">{{ old('offers', $brief->offers) }}</textarea></div>
        </div>
        <div class="mt-4">
            <span class="label">Hành động chính muốn khách làm (CTA)</span>
            @include('mktplan::partials.chips', ['name' => 'primary_cta', 'options' => $O::CTAS, 'selected' => old('primary_cta', $brief->primary_cta), 'multiple' => false])
        </div>
        <div class="mt-4">
            <span class="label">Năng lực sản xuất nội dung</span>
            @include('mktplan::partials.chips', ['name' => 'capacity', 'options' => $O::CAPACITY, 'selected' => old('capacity', $brief->capacity ?? [])])
            <p class="help">Dùng để chọn định dạng bài phù hợp (không có người quay thì hạn chế video) và chỉnh nhịp đăng.</p>
        </div>
    </section>

    {{-- 3. Persona (lưu riêng) --}}
    <section class="card p-5" id="personas">
        <div class="flex items-center gap-3">
            <div>
                <h2 class="font-semibold text-[15px]">Persona khách hàng</h2>
                <p class="text-[13px] text-ink-2">1–{{ $O::MAX_PERSONAS }} chân dung khách hàng ({{ $O::BUSINESS_TYPES[$brief->business_type]['label'] }}). Target quảng cáo được gợi ý tự động từ persona.</p>
            </div>
            @if ($brief->personas->count() < $O::MAX_PERSONAS)
                <a href="{{ route('mktplan.personas.create') }}" class="btn btn-sm ml-auto"><i class="ti ti-plus"></i>Thêm persona</a>
            @endif
        </div>
        @if ($brief->personas->isEmpty())
            <p class="mt-4 rounded-md bg-surface-2 px-3 py-3 text-[13px] text-ink-2">Chưa có persona. Lưu phần loại hình B2B/B2C ở trên trước, rồi bấm "Thêm persona".</p>
        @else
            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($brief->personas as $p)
                    @php($core = \App\Modules\MktPlan\Support\PersonaFields::coreKeys($brief->business_type))
                    @php($missing = count(array_diff($core, array_keys($p->data ?? []))))
                    <a href="{{ route('mktplan.personas.edit', $p) }}" class="rounded-md border border-line p-3 hover:border-line-strong hover:bg-surface-2 block">
                        <div class="flex items-center gap-2">
                            <i class="ti ti-user-circle text-lg text-ink-3"></i><span class="font-medium truncate">{{ $p->name }}</span>
                            @if ($p->is_primary)<span class="badge badge-accent ml-auto">Chính</span>@endif
                        </div>
                        <p class="mt-1 text-xs {{ $missing ? 'text-warning' : 'text-ink-3' }}">{{ $missing ? "Còn thiếu {$missing} ý chính" : 'Đủ các ý chính' }}</p>
                    </a>
                @endforeach
            </div>
        @endif
    </section>

    {{-- 4. Định hướng nội dung --}}
    @php($voice = old('voice', $brief->voice ?? []))
    @php($pillars = old('pillars', $brief->pillars ?? []))
    <section class="card p-5" id="content">
        <h2 class="font-semibold text-[15px]">Định hướng nội dung</h2>
        <p class="text-[13px] text-ink-2 mb-4">Giọng văn và trụ cột nội dung dùng cho mọi bài nháp.</p>

        <span class="label">Giọng thương hiệu</span>
        <div class="grid gap-x-8 gap-y-3 sm:grid-cols-2 max-w-3xl">
            @foreach ($O::VOICE_AXES as $axis => [$left, $right])
                <div x-data="{ v: {{ (int) ($voice[$axis] ?? 3) }} }">
                    <div class="flex text-xs text-ink-2"><span>{{ $left }}</span><span class="ml-auto">{{ $right }}</span></div>
                    <input type="range" min="1" max="5" step="1" name="voice[{{ $axis }}]" x-model="v" class="w-full accent-[var(--accent)]" aria-label="{{ $left }} – {{ $right }}">
                </div>
            @endforeach
        </div>
        <div class="mt-4 max-w-sm">
            <label class="label" for="pronoun">Xưng hô</label>
            <input class="input" id="pronoun" name="voice[pronoun]" list="pronouns" value="{{ $voice['pronoun'] ?? '' }}" placeholder="Chọn hoặc gõ">
            <datalist id="pronouns">@foreach ($O::PRONOUNS as $p)<option value="{{ $p }}">@endforeach</datalist>
        </div>

        <div class="mt-5" x-data="{ rows: @js(array_values($pillars) ?: [['name' => '', 'description' => '']]), max: {{ $O::MAX_PILLARS }} }">
            <span class="label">Trụ cột nội dung (3–{{ $O::MAX_PILLARS }})</span>
            <p class="help -mt-1 mb-2">Các chủ đề lớn mà mọi bài đăng đều thuộc về một trong số đó. VD: Kiến thức chăm sóc răng · Câu chuyện khách hàng · Hậu trường phòng khám.</p>
            <div class="space-y-2">
                <template x-for="(row, i) in rows" :key="i">
                    <div class="flex gap-2 items-start">
                        <input class="input sm:w-56 shrink-0" :name="`pillars[${i}][name]`" x-model="row.name" placeholder="Tên trụ cột" aria-label="Tên trụ cột">
                        <input class="input" :name="`pillars[${i}][description]`" x-model="row.description" placeholder="Mô tả ngắn: nói về gì, nhằm mục đích gì" aria-label="Mô tả trụ cột">
                        <button type="button" class="btn btn-ghost btn-icon shrink-0" @click="rows.splice(i, 1)" aria-label="Xoá trụ cột"><i class="ti ti-x"></i></button>
                    </div>
                </template>
            </div>
            <button type="button" class="btn btn-sm mt-2" x-show="rows.length < max" @click="rows.push({ name: '', description: '' })"><i class="ti ti-plus"></i>Thêm trụ cột</button>
        </div>

        <div class="mt-5 grid gap-4 sm:grid-cols-2">
            <div><label class="label" for="dos">Nên nói</label><textarea class="input min-h-[76px] py-2" id="dos" name="dos" placeholder="Thông điệp, cách diễn đạt muốn dùng">{{ old('dos', $brief->dos) }}</textarea></div>
            <div><label class="label" for="donts">Không được nói</label><textarea class="input min-h-[76px] py-2" id="donts" name="donts" placeholder="Cam kết không được hứa, chủ đề nhạy cảm, đối thủ không nhắc tên">{{ old('donts', $brief->donts) }}</textarea></div>
            <div><label class="label" for="banned_words">Từ ngữ cấm</label><input class="input" id="banned_words" name="banned_words" value="{{ old('banned_words', $brief->banned_words) }}" placeholder="Cách nhau bằng dấu phẩy"></div>
            <div><label class="label" for="sample_links">Bài mẫu khách thích (link)</label><textarea class="input min-h-[36px] py-2" id="sample_links" name="sample_links" placeholder="Mỗi dòng một link">{{ old('sample_links', $brief->sample_links) }}</textarea></div>
        </div>
    </section>

    <div class="sticky bottom-3 z-10 flex justify-end">
        <x-submit-button class="shadow-lg"><i class="ti ti-device-floppy"></i>Lưu brief</x-submit-button>
    </div>
</form>

{{-- Cột phải: độ đầy đủ --}}
@php($c = $completeness)
<aside class="card p-4 xl:sticky xl:top-20">
    <div class="flex items-baseline gap-2">
        <h2 class="font-semibold text-[14px]">Độ đầy đủ</h2>
        <span class="ml-auto text-lg font-semibold num {{ $c['ready'] ? 'text-success' : '' }}">{{ $c['percent'] }}%</span>
    </div>
    <div class="mt-2 h-1.5 rounded-full bg-surface-3 overflow-hidden"><div class="h-full rounded-full {{ $c['ready'] ? 'bg-success' : 'bg-accent' }}" style="width: {{ $c['percent'] }}%"></div></div>
    <ul class="mt-4 space-y-3">
        @foreach ($c['sections'] as $key => $s)
            <li>
                <a href="#{{ $key }}" class="flex items-center gap-2 text-[13px] font-medium hover:text-accent">
                    <i class="ti {{ $s['missing'] ? 'ti-circle-dashed text-ink-3' : 'ti-circle-check text-success' }}"></i>{{ $s['label'] }}
                    <span class="ml-auto text-xs text-ink-3 num">{{ $s['done'] }}/{{ $s['total'] }}</span>
                </a>
                @if ($s['missing'])
                    <ul class="mt-1 ml-6 text-xs text-ink-2 space-y-0.5">@foreach ($s['missing'] as $m)<li>{{ $m }}</li>@endforeach</ul>
                @endif
            </li>
        @endforeach
    </ul>
    <p class="mt-4 text-xs text-ink-3">Tính theo dữ liệu đã lưu. Bấm "Lưu brief" để cập nhật.</p>
</aside>
</div>
@endsection
