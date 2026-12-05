{{-- Danh sách + form thêm nguồn cho một tầng (hệ thống / ngành / công ty) --}}
<div class="overflow-x-auto">
<table class="table">
    <thead><tr><th>Loại</th><th>Giá trị</th><th>Nhãn</th><th>Trạng thái</th><th></th></tr></thead>
    <tbody>
    @forelse ($sources as $s)
        <tr class="{{ $s->is_active ? '' : 'opacity-50' }}">
            <td class="text-[13px]">{{ $s->type }}</td>
            <td class="text-[13px] font-medium break-all">{{ $s->value }}</td>
            <td class="text-[13px] text-ink-2">{{ $s->label }}</td>
            <td>@if ($s->is_active)<span class="badge badge-success">Bật</span>@else<span class="badge">Tắt</span>@endif</td>
            <td class="text-right whitespace-nowrap">
                <form method="POST" action="{{ route('radar.admin.sources.toggle', $s) }}" class="inline">@csrf @method('PATCH')<button class="btn btn-ghost btn-sm">{{ $s->is_active ? 'Tắt' : 'Bật' }}</button></form>
                <form method="POST" action="{{ route('radar.admin.sources.destroy', $s) }}" class="inline" onsubmit="return confirm('Xoá nguồn này?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-danger btn-sm"><i class="ti ti-trash"></i></button></form>
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-center text-ink-2 py-5 text-[13px]">Chưa có nguồn nào ở tầng này.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<form method="POST" action="{{ route('radar.admin.sources.store') }}" class="p-4 border-t border-line grid sm:grid-cols-[220px_1fr_180px_auto] gap-2 items-end">
    @csrf
    @isset($companyId)<input type="hidden" name="company_id" value="{{ $companyId }}">@endisset
    @isset($industryId)<input type="hidden" name="industry_id" value="{{ $industryId }}">@endisset
    <div><label class="label">Loại</label><select class="select" name="type">@foreach (config('radar.source_types') as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
    <div><label class="label">Giá trị (nhiều giá trị: mỗi dòng hoặc cách nhau dấu phẩy)</label><textarea class="input h-auto py-2" rows="1" name="values" required placeholder="bánh kem, bánh sinh nhật"></textarea></div>
    <div><label class="label">Nhãn (tuỳ chọn)</label><input class="input" name="label"></div>
    <button class="btn">Thêm</button>
</form>
