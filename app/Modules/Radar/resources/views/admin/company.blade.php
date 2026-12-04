@extends('radar::admin.layout', ['title' => $company->name])
@section('radar')
<a href="{{ route('radar.admin.config') }}" class="text-[13px] text-ink-2 hover:underline"><i class="ti ti-arrow-left"></i> Cấu hình</a>
<div class="flex flex-wrap items-center gap-2 mt-2 mb-4">
    <h2 class="text-lg font-semibold">{{ $company->name }}</h2>
    <form method="POST" action="{{ route('radar.admin.companies.module', $company) }}">@csrf<button class="badge {{ $enabled ? 'badge-success' : '' }} cursor-pointer">{{ $enabled ? 'Radar đang bật' : 'Radar đang tắt — bấm để bật' }}</button></form>
    <a href="{{ route('radar.admin.scores', ['company_id' => $company->id]) }}" class="btn btn-ghost btn-sm ml-auto">Xem điểm</a>
    <a href="{{ route('radar.admin.ideas', ['company_id' => $company->id]) }}" class="btn btn-ghost btn-sm">Xem ý tưởng</a>
</div>
<div class="grid xl:grid-cols-2 gap-5">
    <section class="card p-4">
        <h3 class="font-semibold text-[14px] mb-3">Hồ sơ doanh nghiệp</h3>
        <form method="POST" action="{{ route('radar.admin.companies.update', $company) }}" class="space-y-3">
            @csrf @method('PUT')
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label">Ngành</label><select class="select" name="industry_id"><option value="">—</option>@foreach ($industries as $i)<option value="{{ $i->id }}" @selected(old('industry_id', $profile->industry_id) == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
                <div><label class="label">Ngách</label><input class="input" name="niche" value="{{ old('niche', $profile->niche) }}"></div>
            </div>
            <div><label class="label">Sản phẩm chính</label><textarea class="input h-auto py-2" rows="3" name="products">{{ old('products', $profile->products) }}</textarea></div>
            <div><label class="label">Điểm khác biệt</label><textarea class="input h-auto py-2" rows="2" name="usp">{{ old('usp', $profile->usp) }}</textarea></div>
            <div><label class="label">Khách hàng mục tiêu</label><textarea class="input h-auto py-2" rows="2" name="audience">{{ old('audience', $profile->audience) }}</textarea></div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label">Khu vực kinh doanh</label><input class="input" name="region" value="{{ old('region', $profile->region) }}"></div>
                <div><label class="label">Giọng thương hiệu</label><input class="input" name="brand_voice" value="{{ old('brand_voice', $profile->brand_voice) }}"></div>
            </div>
            <div><label class="label">Năng lực sản xuất nội dung</label><textarea class="input h-auto py-2" rows="2" name="production_capacity">{{ old('production_capacity', $profile->production_capacity) }}</textarea></div>
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label">Kênh đang dùng (dấu phẩy)</label><input class="input" name="channels" value="{{ old('channels', implode(', ', $profile->channels ?? [])) }}" placeholder="TikTok, Facebook"></div>
                <div><label class="label">Chủ đề không đụng tới</label><input class="input" name="forbidden_topics" value="{{ old('forbidden_topics', implode(', ', $profile->forbidden_topics ?? [])) }}" placeholder="chính trị, giật gân"></div>
            </div>
            <p class="help">Từ khoá thương hiệu lấy từ trang sửa công ty: {{ implode(', ', $company->brand_keywords ?? []) ?: 'chưa có' }}.</p>
            <button class="btn btn-primary">Lưu hồ sơ</button>
        </form>
    </section>
    <div class="space-y-5">
        <section class="card">
            <header class="px-4 py-3 border-b border-line"><h3 class="font-semibold text-[14px]">Đối thủ</h3><p class="text-xs text-ink-2">Radar theo dõi quảng cáo của các trang này trên Ad Library (cần ID hoặc link trang Facebook).</p></header>
            <ul class="divide-y divide-line">
                @forelse ($competitors as $c)
                    <li class="px-4 py-2.5 flex items-start gap-2 text-[13px]">
                        <div class="min-w-0"><div class="font-medium">{{ $c->name }}</div>
                            <div class="text-xs text-ink-3 break-all">{{ collect([$c->facebook_page, $c->tiktok_handle ? '@'.ltrim($c->tiktok_handle, '@') : null, $c->website])->filter()->implode(' · ') }}</div></div>
                        <form method="POST" action="{{ route('radar.admin.competitors.destroy', $c) }}" class="ml-auto" onsubmit="return confirm('Xoá đối thủ?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-danger btn-sm"><i class="ti ti-trash"></i></button></form>
                    </li>
                @empty
                    <li class="px-4 py-4 text-center text-ink-2 text-[13px]">Chưa có đối thủ.</li>
                @endforelse
            </ul>
            <form method="POST" action="{{ route('radar.admin.competitors.store', $company) }}" class="p-4 border-t border-line grid grid-cols-2 gap-2">
                @csrf
                <input class="input" name="name" required placeholder="Tên đối thủ">
                <input class="input" name="facebook_page" placeholder="ID / link trang Facebook">
                <input class="input" name="tiktok_handle" placeholder="@tiktok">
                <input class="input" name="website" placeholder="Website">
                <button class="btn col-span-2">Thêm đối thủ</button>
            </form>
        </section>
        <section class="card">
            <header class="px-4 py-3 border-b border-line"><h3 class="font-semibold text-[14px]">Nguồn riêng của công ty</h3><p class="text-xs text-ink-2">Thêm vào nguồn của ngành và hệ thống. Dùng "Loại trừ" để chặn từ hoặc tên miền không muốn thấy.</p></header>
            @include('radar::admin.partials-sources', ['sources' => $sources, 'companyId' => $company->id])
        </section>
    </div>
</div>
@endsection
