{{-- Thanh trạng thái: hoàn thành / đang làm / chưa bắt đầu --}}
<div class="flex h-2 w-full overflow-hidden rounded-full bg-surface-3" title="Hoàn tất {{ $s['done_pct'] }}% · Đang thực hiện {{ $s['in_progress_pct'] }}% · Chưa thực hiện {{ $s['not_started_pct'] }}%">
    <div class="bg-success" style="width: {{ $s['done_pct'] }}%"></div>
    <div class="bg-accent" style="width: {{ $s['in_progress_pct'] }}%"></div>
</div>
