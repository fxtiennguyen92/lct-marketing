@extends('radar::admin.layout', ['title' => $def['label']])
@section('radar')
<div class="flex flex-wrap items-center gap-2 mb-3">
    <div class="segmented">
        @foreach ($kinds as $k)
            <a href="{{ route('radar.admin.raw', [$source, 'kind' => $k] + \Illuminate\Support\Arr::except($filters, ['latest'])) }}" class="px-3 h-7 inline-flex items-center rounded-md text-[13px] {{ $k === $kind ? 'bg-surface text-ink shadow-sm' : 'text-ink-2' }}">{{ $def['kinds'][$k]['label'] ?? $k }}</a>
        @endforeach
    </div>
    <a href="{{ route('radar.admin.raw.export', [$source] + request()->query() + ['kind' => $kind]) }}" class="btn btn-sm ml-auto"><i class="ti ti-file-spreadsheet"></i>Xuất CSV</a>
</div>

<form method="GET" class="card p-3 mb-4 grid gap-2 sm:grid-cols-[1fr_auto_auto_auto_auto_auto_auto] items-end">
    <input type="hidden" name="kind" value="{{ $kind }}">
    <div><label class="label">Tìm</label><input class="input" name="q" value="{{ $filters['q'] }}" placeholder="Tên, hashtag, từ khoá…"></div>
    <div><label class="label">Từ ngày</label><input class="input" type="date" name="from" value="{{ $filters['from'] }}"></div>
    <div><label class="label">Đến ngày</label><input class="input" type="date" name="to" value="{{ $filters['to'] }}"></div>
    <div><label class="label">Ngành</label>
        <select class="select" name="industry_id"><option value="">Tất cả</option>@foreach ($industries as $i)<option value="{{ $i->id }}" @selected($filters['industry_id'] == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
    <div><label class="label">Sắp xếp</label>
        <select class="select" name="sort"><option value="recent" @selected($filters['sort'] === 'recent')>Mới thu</option><option value="metric" @selected($filters['sort'] === 'metric')>Chỉ số cao</option><option value="title" @selected($filters['sort'] === 'title')>Tên A-Z</option></select></div>
    <label class="flex items-center gap-1.5 text-[13px] h-9"><input type="hidden" name="latest" value="0"><input type="checkbox" name="latest" value="1" @checked($filters['latest'])>Mỗi mục 1 dòng</label>
    <button class="btn">Lọc</button>
</form>

<div class="card overflow-x-auto">
    <table class="table">
        <thead><tr>
            <th>Tiêu đề</th>
            @foreach ($columns as $label => $path)<th>{{ $label }}</th>@endforeach
            <th class="text-right">Chỉ số</th><th>Ngành</th><th>Thu lúc</th><th></th>
        </tr></thead>
        <tbody>
        @forelse ($items as $item)
            <tr>
                <td class="font-medium max-w-[360px]"><a href="{{ route('radar.admin.raw.item', $item) }}" class="hover:underline line-clamp-2">{{ $item->title ?: $item->external_key }}</a></td>
                @foreach ($columns as $path)
                    @php($v = $item->field($path))
                    <td class="text-[13px] {{ is_numeric($v) ? 'text-right num' : 'text-ink-2' }} max-w-[240px]">
                        @if (is_string($v) && str_starts_with($v, 'http'))<a href="{{ $v }}" target="_blank" rel="noopener" class="text-accent hover:underline">Mở</a>@else @include('radar::partials.num', ['value' => $v]) @endif
                    </td>
                @endforeach
                <td class="text-right num">@include('radar::partials.num', ['value' => $item->metric])</td>
                <td class="text-ink-2 text-[13px]">{{ $item->industry?->name ?? '—' }}</td>
                <td class="text-ink-2 text-[13px] whitespace-nowrap">{{ $item->collected_at->format('d/m H:i') }}</td>
                <td class="text-right"><a href="{{ route('radar.admin.raw.item', $item) }}" class="btn btn-ghost btn-sm">{{ $hasSeries ? 'Biểu đồ' : 'Chi tiết' }}</a></td>
            </tr>
        @empty
            <tr><td colspan="{{ count($columns) + 5 }}" class="text-center text-ink-2 py-10">Không có dữ liệu trong khoảng này. Thử nới khoảng ngày hoặc kiểm tra collector <code>{{ $source }}</code> đã bật trong radar chưa.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $items->links() }}</div>
@endsection
