{{-- Tiêu đề + nút chung của 2 trang Tiến độ thực hiện (tổng quan / chi tiết) --}}
<div class="flex flex-wrap items-center gap-3 mb-4">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2.5 min-w-0">
            <x-company-logo :company="$company" :size="30" /><span class="truncate">{{ $heading }}</span>
        </h1>
        <p class="text-[13px] text-ink-2 mt-0.5">{{ $files->count() }} file Google Sheet · cập nhật {{ $files->max('last_imported_at')?->format('d/m/Y H:i') ?? 'chưa nhập' }} · trễ tính đến hôm nay {{ now()->format('d/m/Y') }}</p>
    </div>
    <div class="ml-auto flex flex-wrap items-center gap-2">
        <form method="POST" action="{{ route('progress.refresh') }}" x-data="busyForm" @submit="submit">@csrf
            <button class="btn btn-sm" :disabled="busy" title="Đọc lại các file Google Sheet"><i class="ti" :class="busy ? 'ti-loader-2 animate-spin' : 'ti-refresh'"></i><span x-text="busy ? 'Đang cập nhật…' : 'Cập nhật dữ liệu'">Cập nhật dữ liệu</span></button>
        </form>
        @if (request()->routeIs('progress.tasks'))
            <a href="{{ route('progress.report', $filters) }}" class="btn btn-sm"><i class="ti ti-chart-bar"></i>Xem tổng quan</a>
        @else
            <a href="{{ route('progress.tasks', $filters) }}" class="btn btn-sm"><i class="ti ti-list-details"></i>Xem chi tiết dữ liệu</a>
        @endif
        @if (auth()->user()->isStaff())
            <a href="{{ route('progress.setup.index') }}" class="btn btn-ghost btn-sm"><i class="ti ti-adjustments"></i>Cấu hình nguồn</a>
        @endif
    </div>
</div>
@include('partials.flash')
@if ($errors->any())
    <div class="mb-4 rounded-md px-3 py-2.5 text-[13px] bg-danger-soft">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif

{{-- Bộ lọc: khoảng ngày + kênh (+ thêm ở trang chi tiết) --}}
<form method="GET" class="card p-3 mb-4 flex flex-wrap items-end gap-2">
    <div>
        <span class="label">Khoảng thời gian</span>
        <div class="segmented">
            @foreach (\App\Modules\Progress\Http\Controllers\ReportController::PRESETS as $k => $label)
                <a href="{{ route(request()->route()->getName(), array_filter(['range' => $k === '1m' ? null : $k, 'channel' => $filters['channel'] ?? null] + ($extra ?? []))) }}"
                   class="px-3 h-7 inline-flex items-center rounded-md text-[13px] {{ $range['preset'] === $k ? 'bg-surface text-ink shadow-sm' : 'text-ink-2' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
    @if ($range['preset'] === 'all')<input type="hidden" name="range" value="all">@endif
    <div><label class="label" for="from">Từ ngày</label><input class="input w-auto" type="date" id="from" name="from" value="{{ $range['from'] }}"></div>
    <div><label class="label" for="to">Đến ngày</label><input class="input w-auto" type="date" id="to" name="to" value="{{ $range['to'] }}"></div>
    <div><label class="label" for="channel">Kênh</label>
        <select class="select w-auto" id="channel" name="channel"><option value="">Tất cả kênh</option>@foreach ($channelOptions as $o)<option @selected(($filters['channel'] ?? '') === $o)>{{ $o }}</option>@endforeach<option value="__none__" @selected(($filters['channel'] ?? '') === '__none__')>(Chưa ghi kênh)</option></select></div>
    {{ $slot ?? '' }}
    <button class="btn">Lọc</button>
    <span class="text-xs text-ink-3 self-center ml-auto">{{ $range['label'] }} · task có thời gian thực hiện nằm trong khoảng này</span>
</form>
