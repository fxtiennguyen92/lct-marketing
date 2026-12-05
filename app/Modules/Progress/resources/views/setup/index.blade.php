@extends('layouts.app', ['title' => 'Google Sheet tiến độ'])
@section('content')
<div class="flex flex-wrap items-center gap-3 mb-5">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2"><i class="ti ti-table text-accent"></i>Google Sheet tiến độ</h1>
        <p class="text-[13px] text-ink-2 mt-0.5">{{ $company->name }} · đọc các sheet có tên bắt đầu bằng "Timeline ", đưa task vào báo cáo Tiến độ thực hiện.</p>
    </div>
    @if ($files->contains(fn ($f) => $f->last_imported_at))
        <a href="{{ route('progress.report') }}" class="btn ml-auto"><i class="ti ti-list-check"></i>Xem Tiến độ thực hiện</a>
    @endif
</div>
@include('partials.flash')
@if ($errors->any())
    <div class="mb-4 rounded-md px-3 py-2.5 text-[13px] bg-danger-soft">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif

{{-- 1. Các file --}}
<section class="card mb-5">
    <header class="px-4 py-3 border-b border-line">
        <h2 class="font-semibold text-[14px]">1. File Google Sheet</h2>
        <p class="text-xs text-ink-2 mt-0.5">
            Có thể kết nối nhiều file (vd quý 1, quý 2). Nhập file nào chỉ thay dữ liệu của file đó, dữ liệu các file khác giữ nguyên.
            Chia sẻ file cho <code class="select-all">{{ $saEmail ?? 'email Service Account' }}</code> (quyền Người xem) hoặc đặt "Bất kỳ ai có đường liên kết"; bật <b>Google Sheets API</b> trong Google Cloud project của Service Account.
        </p>
        @unless ($saConfigured)<p class="mt-2 rounded-md px-3 py-2 text-[13px] bg-warning-soft">Chưa cấu hình Service Account Google (Quản trị → Cài đặt). Cần có để đọc file.</p>@endunless
    </header>
    @if ($files->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>File</th><th class="text-right">Sheet</th><th class="text-right">Task đã nhập</th><th>Nhập lần cuối</th><th></th></tr></thead>
                <tbody>
                @foreach ($files as $f)
                    <tr>
                        <td class="max-w-[420px]">
                            <a href="{{ route('progress.setup.index', ['file' => $f->id]) }}" class="font-medium hover:underline">{{ $f->title ?? $f->spreadsheet_id }}</a>
                            <a href="{{ $f->url }}" target="_blank" rel="noopener" class="text-ink-3 hover:text-accent ml-1" title="Mở file"><i class="ti ti-external-link"></i></a>
                            @if ($f->last_error)<div class="text-xs text-danger">{{ $f->last_error }}</div>@endif
                        </td>
                        <td class="text-right num">{{ $f->sheets_count }}</td>
                        <td class="text-right num">{{ $f->tasks_count }}</td>
                        <td class="text-[13px] text-ink-2">{{ $f->last_imported_at?->format('d/m/Y H:i') ?? 'chưa nhập' }}</td>
                        <td class="text-right whitespace-nowrap">
                            @if (! $source || $f->id !== $source->id)<a href="{{ route('progress.setup.index', ['file' => $f->id]) }}" class="btn btn-ghost btn-sm">Cấu hình</a>@else<span class="badge badge-accent">Đang cấu hình</span>@endif
                            <form method="POST" action="{{ route('progress.setup.destroy', $f) }}" class="inline" onsubmit="return confirm('Xoá file này và toàn bộ task đã nhập từ file này?')">@csrf @method('DELETE')
                                <button class="btn btn-ghost btn-danger btn-icon btn-sm" title="Xoá file"><i class="ti ti-trash"></i></button></form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    <form method="POST" action="{{ route('progress.setup.check') }}" class="p-4 flex flex-wrap gap-2 {{ $files->isNotEmpty() ? 'border-t border-line' : '' }}" x-data="busyForm" @submit="submit">
        @csrf
        <input class="input flex-1 min-w-[280px]" name="url" value="{{ old('url') }}" placeholder="Dán link Google Sheet: https://docs.google.com/spreadsheets/d/…/edit" required>
        <button class="btn btn-primary" :disabled="busy"><i class="ti" :class="busy ? 'ti-loader-2 animate-spin' : 'ti-plug-connected'"></i>Kiểm tra</button>
    </form>
</section>

@if ($source)
{{-- 2. Sheet --}}
<section class="card overflow-x-auto mb-5">
    <header class="px-4 py-3 border-b border-line">
        <h2 class="font-semibold text-[14px]">2. Sheet Timeline của "{{ $source->title }}"</h2>
        <p class="text-xs text-ink-2">Dòng tiêu đề được tìm theo ô có chữ "STT". Sheet để "Bỏ qua" sẽ không nhập và không chọn cột được.</p>
    </header>
    <table class="table">
        <thead><tr><th>Sheet</th><th>Ô STT</th><th>Dữ liệu từ dòng</th><th class="text-right">Số dòng</th><th class="text-right">Đã nhập</th><th class="text-right">Cần xem lại</th><th>Nhập</th></tr></thead>
        <tbody>
        @forelse ($tabs as $t)
            @php($s = $t['sheet'])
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
                <td class="text-right num">{{ $s->row_count }}</td>
                <td class="text-right num">{{ $s->imported_rows }}</td>
                <td class="text-right num {{ $s->warning_count ? 'text-warning' : '' }}">{{ $s->warning_count }}</td>
                <td>
                    <form method="POST" action="{{ route('progress.setup.sheets.toggle', $s) }}">@csrf
                        <button class="badge cursor-pointer {{ $s->included ? 'badge-success' : '' }}" title="Bấm để đổi">{{ $s->included ? 'Có' : 'Bỏ qua' }}</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-ink-2 py-6">Không có sheet nào có tên bắt đầu bằng "Timeline ".</td></tr>
        @endforelse
        </tbody>
    </table>
</section>

{{-- 3. Chọn cột: mỗi sheet một tab --}}
@php($firstTab = collect($tabs)->first(fn ($t) => ! $t['disabled']))
@if ($firstTab)
<section class="card mb-5" x-data="progressMapping(@js(['mappings' => $mappings, 'tab' => $firstTab['sheet']->id, 'warnings' => collect($tabs)->filter(fn ($t) => $t['mapping'] && ! $t['disabled'])->mapWithKeys(fn ($t) => [$t['mapping']->id => (object) $t['warnings']])]))">
    <header class="px-4 pt-3 border-b border-line">
        <h2 class="font-semibold text-[14px]">3. Chọn cột cho từng trường</h2>
        <p class="text-xs text-ink-2 mt-0.5 mb-3">
            Hệ thống tự đoán theo tên cột và kiểu dữ liệu, bạn kiểm tra rồi bấm Lưu (lưu ngay, không tải lại trang). Chỉ sheet đã lưu mới được nhập.
            Một cột có thể dùng cho nhiều trường. % hoàn thành tự tính = KPI thực tế ÷ KPI dự kiến.
        </p>
        <div class="flex gap-1 overflow-x-auto -mb-px" role="tablist">
            @foreach ($tabs as $t)
                @php($sid = $t['sheet']->id)
                @if ($t['disabled'])
                    <span class="shrink-0 px-3 py-2 text-[13px] text-ink-3 border-b-2 border-transparent cursor-not-allowed opacity-60" title="{{ $t['disabled'] }}">
                        <i class="ti ti-lock text-xs"></i> {{ $t['sheet']->title }}
                    </span>
                @else
                    <button type="button" role="tab" @click="tab = {{ $sid }}" :aria-selected="tab === {{ $sid }}"
                            class="shrink-0 px-3 py-2 text-[13px] border-b-2 transition-colors"
                            :class="tab === {{ $sid }} ? 'border-accent text-ink font-medium' : 'border-transparent text-ink-2 hover:text-ink'">
                        {{ $t['sheet']->title }}
                        <i class="ti text-xs ml-0.5" :class="state({{ $t['mapping']->id }}).confirmed ? 'ti-circle-check text-success' : 'ti-alert-circle text-warning'"
                           :title="state({{ $t['mapping']->id }}).confirmed ? 'Đã lưu' : 'Chưa lưu'"></i>
                    </button>
                @endif
            @endforeach
        </div>
    </header>

    @foreach ($tabs as $t)
        @continue($t['disabled'])
        @php($mid = $t['mapping']->id)
        <div x-show="tab === {{ $t['sheet']->id }}" x-cloak class="p-4">
            <div class="flex flex-wrap items-center gap-2 mb-3">
                <span class="badge" :class="state({{ $mid }}).confirmed ? 'badge-success' : 'badge-warning'" x-text="state({{ $mid }}).confirmed ? 'Đã lưu' : 'Chưa lưu: chưa được nhập'"></span>
                <span class="text-xs text-ink-2">Tiêu đề ở ô <code>{{ $t['sheet']->headerCell() }}</code>, dữ liệu từ dòng {{ $t['sheet']->data_start_row }}</span>
                @if ($t['shared'])
                    <span class="text-xs text-ink-2"><i class="ti ti-link"></i> Dùng chung cách chọn cột với: {{ implode(', ', $t['shared']) }} (cùng tiêu đề cột)</span>
                @endif
            </div>
            @unless ($t['mapping']->confirmed)
                @foreach ($t['mapping']->notes ?? [] as $note)<p class="text-xs text-warning mb-1" x-show="!state({{ $mid }}).confirmed"><i class="ti ti-info-circle"></i> {{ $note }}</p>@endforeach
            @endunless

            <div class="grid md:grid-cols-2 gap-x-6 gap-y-2 mt-2">
                @foreach (\App\Modules\Progress\Support\Fields::ALL as $field => $def)
                    <div>
                        <label class="label">{{ $def['label'] }}</label>
                        <select class="select w-full text-[13px]" x-model="state({{ $mid }}).map.{{ $field }}"
                                :class="state({{ $mid }}).errors?.{{ $field }} && 'ring-1 ring-danger'">
                            <option value="">— không dùng —</option>
                            @foreach ($t['columns'] as $c)<option value="{{ $c['value'] }}">{{ $c['text'] }}</option>@endforeach
                        </select>
                        <p class="text-xs text-danger mt-0.5" x-show="state({{ $mid }}).errors?.{{ $field }}" x-text="state({{ $mid }}).errors?.{{ $field }}"></p>
                        <p class="text-xs text-warning mt-0.5" x-show="!state({{ $mid }}).errors?.{{ $field }} && state({{ $mid }}).warnings?.{{ $field }}" x-text="state({{ $mid }}).warnings?.{{ $field }}"></p>
                    </div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2 mt-4">
                <button type="button" class="btn btn-primary btn-sm" @click="save({{ $mid }})" :disabled="state({{ $mid }}).saving">
                    <i class="ti" :class="state({{ $mid }}).saving ? 'ti-loader-2 animate-spin' : 'ti-device-floppy'"></i>Lưu
                </button>
                <a href="{{ route('progress.setup.sheets.preview', $t['sheet']) }}" class="btn btn-sm"><i class="ti ti-eye"></i>Xem trước sheet này</a>
                <span class="text-[13px]" :class="state({{ $mid }}).ok ? 'text-success' : 'text-danger'" x-show="state({{ $mid }}).message" x-text="state({{ $mid }}).message"></span>
            </div>
        </div>
    @endforeach
</section>
@elseif ($tabs)
    <div class="card p-6 text-center text-ink-2 text-[13px] mb-5">Không có sheet nào để chọn cột: tất cả đang "Bỏ qua" hoặc không tìm thấy dòng tiêu đề có STT.</div>
@endif

{{-- 4. Nhập --}}
<section class="card p-4 flex flex-wrap items-end gap-4">
    <form method="POST" action="{{ route('progress.setup.import', $source) }}" x-data="busyForm" @submit="submit">
        @csrf
        <h2 class="font-semibold text-[14px] mb-1">4. Nhập dữ liệu của "{{ $source->title }}"</h2>
        <p class="text-[13px] text-ink-2 mb-2">Đọc lại file này và thay dữ liệu đã nhập trước đó <b>của riêng file này</b>.</p>
        <button class="btn btn-primary" :disabled="busy"><i class="ti" :class="busy ? 'ti-loader-2 animate-spin' : 'ti-database-import'"></i>Nhập dữ liệu</button>
    </form>
    <form method="POST" action="{{ route('progress.setup.settings', $source) }}" class="flex flex-wrap items-end gap-2 ml-auto">
        @csrf
        <div><label class="label">Năm cho ngày ghi thiếu năm (vd "05/12")</label><input class="input w-28" type="number" name="default_year" value="{{ $source->default_year }}" placeholder="{{ now()->year }}"></div>
        <button class="btn">Lưu</button>
    </form>
</section>
@endif
@endsection
