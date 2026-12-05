@extends('radar::admin.layout', ['title' => $industry->name])
@section('radar')
<a href="{{ route('radar.admin.config') }}" class="text-[13px] text-ink-2 hover:underline"><i class="ti ti-arrow-left"></i> Cấu hình</a>
<h2 class="text-lg font-semibold mt-2 mb-4">Ngành: {{ $industry->name }}</h2>
<div class="grid xl:grid-cols-2 gap-5">
    <section class="card p-4">
        <form method="POST" action="{{ route('radar.admin.industries.update', $industry) }}" class="space-y-3">
            @csrf @method('PUT')
            <div class="grid grid-cols-2 gap-2">
                <div><label class="label">Tên</label><input class="input" name="name" value="{{ old('name', $industry->name) }}" required></div>
                <div><label class="label">Mã (slug)</label><input class="input font-mono text-xs" name="slug" value="{{ old('slug', $industry->slug) }}"></div>
            </div>
            <div><label class="label">Mô tả (đưa vào prompt cho AI)</label><textarea class="input h-auto py-2" rows="3" name="description">{{ old('description', $industry->description) }}</textarea></div>
            <div><label class="label">Lịch mùa vụ — mỗi dòng: Tên | tháng | ngày | số ngày chuẩn bị trước</label>
                <textarea class="input h-auto py-2 font-mono text-xs" rows="6" name="seasonal_events" placeholder="Valentine | 2 | 14 | 21">{{ old('seasonal_events', collect($industry->seasonal_events ?? [])->map(fn ($e) => implode(' | ', [$e['name'], $e['month'], $e['day'] ?? '', $e['lead_days'] ?? 21]))->implode("\n")) }}</textarea></div>
            <div><label class="label">Từ cấm theo luật quảng cáo của ngành (cách nhau dấu phẩy)</label><textarea class="input h-auto py-2" rows="2" name="banned_terms">{{ old('banned_terms', implode(', ', $industry->banned_terms ?? [])) }}</textarea></div>
            <div><label class="label">Định dạng nội dung hợp ngành</label><textarea class="input h-auto py-2" rows="2" name="content_formats">{{ old('content_formats', implode(', ', $industry->content_formats ?? [])) }}</textarea></div>
            <label class="flex items-center gap-2 text-[13px]"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($industry->is_active)>Đang dùng</label>
            <div class="flex gap-2">
                <button class="btn btn-primary">Lưu</button>
            </div>
        </form>
        <form method="POST" action="{{ route('radar.admin.industries.destroy', $industry) }}" class="mt-3" onsubmit="return confirm('Xoá ngành này cùng các nguồn của ngành?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-danger btn-sm"><i class="ti ti-trash"></i>Xoá ngành</button></form>
    </section>
    <section class="card">
        <header class="px-4 py-3 border-b border-line">
            <h3 class="font-semibold text-[14px]">Nguồn của ngành</h3>
            <p class="text-xs text-ink-2">Từ khoá, hashtag, RSS, từ khoá Ad Library, ID ngành Creative Center… dùng cho mọi công ty thuộc ngành này.</p>
        </header>
        @include('radar::admin.partials-sources', ['sources' => $sources, 'industryId' => $industry->id])
    </section>
</div>
@endsection
