@extends('layouts.app', ['title' => 'Google Sheet tiến độ'])
@section('content')
<div class="flex flex-wrap items-center gap-3 mb-5">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2"><i class="ti ti-table text-accent"></i>Google Sheet tiến độ</h1>
        <p class="text-[13px] text-ink-2 mt-0.5">{{ $company->name }} · đọc các sheet có tên bắt đầu bằng "Timeline", đưa task vào báo cáo Tiến độ thực hiện.</p>
    </div>
    @if ($source?->last_imported_at)
        <a href="{{ route('progress.report') }}" class="btn ml-auto"><i class="ti ti-list-check"></i>Xem Tiến độ thực hiện</a>
    @endif
</div>
@include('partials.flash')
@if ($errors->any())
    <div class="mb-4 rounded-md px-3 py-2.5 text-[13px] bg-danger-soft">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif

{{-- 1. Link file --}}
<section class="card p-4 mb-5">
    <h2 class="font-semibold text-[14px] mb-1">1. Link Google Sheet</h2>
    @unless ($saConfigured)
        <p class="mb-3 rounded-md px-3 py-2 text-[13px] bg-warning-soft">Chưa cấu hình Service Account Google (Quản trị → Cài đặt). Cần có để đọc file.</p>
    @endunless
    <p class="text-[13px] text-ink-2 mb-3">
        Chia sẻ file cho <code class="select-all">{{ $saEmail ?? 'email Service Account' }}</code> (quyền Người xem), hoặc đặt chia sẻ "Bất kỳ ai có đường liên kết đều xem được".
        Lần đầu dùng, bật thêm <b>Google Sheets API</b> trong Google Cloud project của Service Account.
    </p>
    <form method="POST" action="{{ route('progress.setup.check') }}" class="flex flex-wrap gap-2" x-data="busyForm" @submit="submit">
        @csrf
        <input class="input flex-1 min-w-[280px]" name="url" value="{{ old('url', $source?->url) }}" placeholder="https://docs.google.com/spreadsheets/d/…/edit" required>
        <button class="btn btn-primary" :disabled="busy"><i class="ti" :class="busy ? 'ti-loader-2 animate-spin' : 'ti-plug-connected'"></i>Kiểm tra</button>
    </form>
    @if ($source)
        <div class="mt-3 text-[13px] text-ink-2 flex flex-wrap gap-x-4 gap-y-1">
            <span>File: <b class="text-ink">{{ $source->title }}</b></span>
            <span>Kiểm tra lúc {{ $source->last_checked_at?->format('d/m/Y H:i') }}</span>
            <span>Nhập lần cuối: {{ $source->last_imported_at?->format('d/m/Y H:i') ?? 'chưa' }}</span>
            @if ($source->last_import_summary)<span>{{ $source->last_import_summary['tasks'] ?? 0 }} task · {{ $source->last_import_summary['warnings'] ?? 0 }} ô cần xem lại</span>@endif
        </div>
        @if ($source->last_error)<p class="mt-2 text-[13px] text-danger">Lỗi gần nhất: {{ $source->last_error }}</p>@endif
    @endif
</section>

@if ($source)
{{-- 2. Sheet --}}
<section class="card overflow-x-auto mb-5">
    <header class="px-4 py-3 border-b border-line">
        <h2 class="font-semibold text-[14px]">2. Sheet Timeline</h2>
        <p class="text-xs text-ink-2">Dòng tiêu đề được tìm theo ô có chữ "STT". Các sheet có tiêu đề cột giống nhau dùng chung một mẫu cột.</p>
    </header>
    <table class="table">
        <thead><tr><th>Sheet</th><th>Ô STT</th><th>Dữ liệu từ dòng</th><th>Mẫu cột</th><th class="text-right">Số dòng</th><th class="text-right">Đã nhập</th><th class="text-right">Cần xem lại</th><th>Nhập</th><th></th></tr></thead>
        <tbody>
        @forelse ($sheets as $s)
            <tr class="{{ $s->included ? '' : 'opacity-50' }}">
                <td class="font-medium">{{ $s->title }}</td>
                <td class="text-[13px]">
                    @if ($s->status === 'ok')
                        <code>{{ $s->headerCell() }}</code>
                        @if ($s->two_row_header)<span class="badge" title="Tiêu đề 2 dòng (vd Dự kiến / Thực tế ở dòng trên)">2 dòng</span>@endif
                        @if ($s->outside_default_range)<span class="badge badge-warning" title="STT không nằm trong A1:C5">ngoài A1:C5</span>@endif
                    @else
                        <span class="badge badge-danger">Không thấy ô STT</span>
                    @endif
                </td>
                <td class="text-[13px] num">{{ $s->data_start_row ?? '—' }}</td>
                <td class="text-[13px]">{{ $mappingNames[$s->signature] ?? '—' }}</td>
                <td class="text-right num">{{ $s->row_count }}</td>
                <td class="text-right num">{{ $s->imported_rows }}</td>
                <td class="text-right num {{ $s->warning_count ? 'text-warning' : '' }}">{{ $s->warning_count }}</td>
                <td>
                    <form method="POST" action="{{ route('progress.setup.sheets.toggle', $s) }}">@csrf
                        <button class="badge cursor-pointer {{ $s->included ? 'badge-success' : '' }}">{{ $s->included ? 'Có' : 'Bỏ qua' }}</button>
                    </form>
                </td>
                <td class="text-right">@if ($s->status === 'ok')<a href="{{ route('progress.setup.sheets.preview', $s) }}" class="btn btn-ghost btn-sm">Xem trước</a>@endif</td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-center text-ink-2 py-6">Không có sheet nào có tên bắt đầu bằng "Timeline".</td></tr>
        @endforelse
        </tbody>
    </table>
</section>

{{-- 3. Mẫu cột --}}
<section class="mb-5">
    <h2 class="font-semibold text-[14px] mb-1">3. Chọn cột cho từng trường</h2>
    <p class="text-[13px] text-ink-2 mb-3">
        Hệ thống tự đoán theo tên cột và kiểu dữ liệu. Kiểm tra lại rồi bấm Lưu: chỉ mẫu cột đã lưu mới được nhập, để số liệu đưa vào luôn đúng.
        Mẫu cũ chỉ có một bộ Start / Deadline / KPIs thì để trống phần dự kiến và chọn cột cho phần thực tế.
    </p>
    <div class="grid xl:grid-cols-2 gap-4">
    @foreach ($mappings as $m)
        @php($model = $m['model'])
        <form method="POST" action="{{ route('progress.setup.mappings.update', $model) }}" class="card p-4">
            @csrf @method('PUT')
            <div class="flex flex-wrap items-center gap-2 mb-1">
                <h3 class="font-semibold">{{ $m['name'] }}</h3>
                @if ($model->confirmed)<span class="badge badge-success">Đã lưu</span>@else<span class="badge badge-warning">Chưa lưu: chưa được nhập</span>@endif
            </div>
            <p class="text-xs text-ink-2 mb-3">Dùng cho {{ $m['sheets']->count() }} sheet: {{ $m['sheets']->pluck('title')->implode(', ') }}</p>
            @foreach ($model->confirmed ? [] : ($model->notes ?? []) as $note)<p class="text-xs text-warning mb-1"><i class="ti ti-info-circle"></i> {{ $note }}</p>@endforeach
            <table class="table mt-2">
                <tbody>
                @foreach (\App\Modules\Progress\Support\Fields::ALL as $field => $def)
                    <tr>
                        <td class="text-[13px] font-medium whitespace-nowrap w-40">{{ $def['label'] }}</td>
                        <td>
                            <select class="select w-full text-[13px]" name="map[{{ $field }}]">
                                <option value="">— không dùng —</option>
                                @foreach ($model->labels as $i => $label)
                                    @php($letter = $m['first'] ? \App\Modules\Progress\Support\Cells::columnLetter($m['first']->header_col - 1 + $i) : $i + 1)
                                    <option value="{{ $i }}" @selected(($model->mapping[$field] ?? null) === $i)>{{ $letter }} · {{ $label !== '' ? $label : '(không tên)' }}{{ isset($m['profile'][$i]) ? ' — '.$m['profile'][$i]['hint'] : '' }}</option>
                                @endforeach
                            </select>
                            @if (isset($m['warnings'][$field]))<p class="text-xs text-warning mt-1">{{ $m['warnings'][$field] }}</p>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="flex flex-wrap gap-2 mt-3">
                <button class="btn btn-primary btn-sm" name="then" value="stay"><i class="ti ti-device-floppy"></i>Lưu</button>
                <button class="btn btn-sm" name="then" value="preview"><i class="ti ti-eye"></i>Lưu và xem trước</button>
            </div>
        </form>
    @endforeach
    </div>
</section>

{{-- 4. Nhập --}}
<section class="card p-4 flex flex-wrap items-end gap-4">
    <form method="POST" action="{{ route('progress.setup.import') }}" x-data="busyForm" @submit="submit">
        @csrf
        <h2 class="font-semibold text-[14px] mb-1">4. Nhập dữ liệu</h2>
        <p class="text-[13px] text-ink-2 mb-2">Đọc lại file và thay toàn bộ dữ liệu tiến độ đã nhập trước đó.</p>
        <button class="btn btn-primary" :disabled="busy"><i class="ti" :class="busy ? 'ti-loader-2 animate-spin' : 'ti-database-import'"></i>Nhập dữ liệu</button>
    </form>
    <form method="POST" action="{{ route('progress.setup.settings') }}" class="flex flex-wrap items-end gap-3 ml-auto">
        @csrf
        <label class="flex items-center gap-2 text-[13px] h-9"><input type="checkbox" name="auto_sync" value="1" @checked($source->auto_sync)>Tự đồng bộ mỗi sáng</label>
        <div><label class="label">Năm cho ngày ghi thiếu năm</label><input class="input w-28" type="number" name="default_year" value="{{ $source->default_year }}" placeholder="{{ now()->year }}"></div>
        <button class="btn">Lưu</button>
    </form>
    <form method="POST" action="{{ route('progress.setup.destroy') }}" onsubmit="return confirm('Xoá kết nối và toàn bộ dữ liệu tiến độ đã nhập?')">
        @csrf @method('DELETE')
        <button class="btn btn-ghost btn-danger btn-sm"><i class="ti ti-trash"></i>Xoá kết nối</button>
    </form>
</section>
@endif
@endsection
