{{-- Cột "Độ đầy đủ" của trang Brief. Tham số: $completeness --}}
@php($c = $completeness)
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
