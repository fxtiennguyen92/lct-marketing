@extends('layouts.app', ['title' => $company->exists ? 'Sửa công ty' : 'Thêm công ty'])
@section('content')
<div class="max-w-2xl">
    <a href="{{ route('admin.companies.index') }}" class="text-[13px] text-ink-2 hover:text-ink inline-flex items-center gap-1 mb-3"><i class="ti ti-arrow-left"></i>Công ty</a>
    <h1 class="text-xl font-semibold tracking-tight mb-5">{{ $company->exists ? $company->name : 'Thêm công ty' }}</h1>
    @include('partials.flash')
    <form method="POST" action="{{ $company->exists ? route('admin.companies.update', $company) : route('admin.companies.store') }}" class="card p-5 space-y-5" enctype="multipart/form-data">
        @csrf
        @if ($company->exists) @method('PUT') @endif
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label" for="name">Tên công ty</label>
                <input class="input" id="name" name="name" value="{{ old('name', $company->name) }}" required>
            </div>
            <div>
                <label class="label" for="website">Website</label>
                <input class="input" id="website" name="website" type="url" value="{{ old('website', $company->website) }}" placeholder="https://congty.vn">
            </div>
        </div>
        <div x-data="{ preview: @js($company->logoUrl()), remove: false, pick(e) { const f = e.target.files[0]; if (f) { this.preview = URL.createObjectURL(f); this.remove = false; } } }">
            <span class="label">Logo <span class="font-normal text-ink-3">· tuỳ chọn</span></span>
            <div class="flex items-center gap-4">
                {{-- Xem trước trên nền sáng và nền tối để kiểm tra logo dễ nhìn ở cả hai giao diện --}}
                <div class="flex gap-2 shrink-0" aria-hidden="true">
                    <template x-for="bg in ['#ffffff', '#0e1428']">
                        <div class="w-16 h-16 rounded-md flex items-center justify-center" :style="`background:${bg}`">
                            <template x-if="preview && !remove">
                                <img :src="preview" alt="" class="company-logo w-11 h-11" :style="bg !== '#ffffff' && 'box-shadow: 0 0 0 1px rgb(255 255 255 / .3)'">
                            </template>
                            <template x-if="!preview || remove">
                                <span class="company-logo company-logo-initials w-11 h-11 text-base">{{ $company->exists ? $company->initials() : '?' }}</span>
                            </template>
                        </div>
                    </template>
                </div>
                <div class="min-w-0 space-y-2">
                    <input type="file" name="logo" accept="image/png,image/jpeg,image/webp" class="text-[13px] max-w-full" @change="pick($event)">
                    <p class="help mt-0">PNG, JPG hoặc WebP, tối đa 1 MB. Nên dùng ảnh vuông, nền trong suốt.</p>
                    @if ($company->logoUrl())
                        <label class="flex items-center gap-2 text-[13px] text-ink-2">
                            <input type="hidden" name="remove_logo" value="0">
                            <input type="checkbox" name="remove_logo" value="1" x-model="remove" class="accent-[var(--accent)]"> Xoá logo hiện tại
                        </label>
                    @endif
                </div>
            </div>
        </div>
        <div>
            <label class="label" for="brand_keywords">Từ khóa thương hiệu <span class="font-normal text-ink-3">· tuỳ chọn</span></label>
            <input class="input" id="brand_keywords" name="brand_keywords" value="{{ old('brand_keywords', implode(', ', $company->brand_keywords ?? [])) }}" placeholder="licortech, lct">
            <p class="help">Tên thương hiệu và các cách viết khác, phân cách bằng dấu phẩy. Chỉ dùng cho widget "Thương hiệu và không thương hiệu": tách lượt nhấp Google của người tìm đúng tên công ty (độ nhận diện) với người tìm theo nhu cầu (hiệu quả SEO thật). Để trống nếu không dùng widget này.</p>
        </div>
        <div>
            <span class="label">Người dùng được xem dashboard</span>
            <div class="grid sm:grid-cols-2 gap-1 max-h-60 overflow-auto rounded-md border border-line p-2">
                @php($selected = old('users', $company->users->pluck('id')->all()))
                @forelse ($users as $u)
                    <label class="flex items-center gap-2 px-2 py-1.5 rounded hover:bg-surface-2 text-[13px] cursor-pointer">
                        <input type="checkbox" name="users[]" value="{{ $u->id }}" @checked(in_array($u->id, $selected)) class="accent-[var(--accent)]">
                        <span class="truncate">{{ $u->name }} <span class="text-ink-3">{{ $u->email }}</span></span>
                    </label>
                @empty
                    <p class="text-[13px] text-ink-3 px-2 py-1">Chưa có người dùng thường. Quản trị và quản lý luôn xem được mọi công ty.</p>
                @endforelse
            </div>
        </div>
        <label class="flex items-center gap-2 text-[13px]">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $company->is_active)) class="accent-[var(--accent)]"> Đang hoạt động
        </label>
        <div class="flex items-center gap-2 pt-2 border-t border-line">
            <button class="btn btn-primary">Lưu</button>
            <a href="{{ route('admin.companies.index') }}" class="btn btn-ghost">Huỷ</a>
        </div>
    </form>

    @if ($company->exists && auth()->user()->isAdmin())
        <form method="POST" action="{{ route('admin.companies.destroy', $company) }}" class="mt-6" onsubmit="return confirm('Xoá {{ $company->name }} cùng toàn bộ dữ liệu đã lưu? Không thể hoàn tác.')">
            @csrf @method('DELETE')
            <button class="btn btn-ghost btn-danger"><i class="ti ti-trash"></i>Xoá công ty</button>
        </form>
    @endif
</div>
@endsection
