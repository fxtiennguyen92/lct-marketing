{{-- Bảng chi phí (dùng ở trang Ngân sách và bản PDF). Tham số: $plan, $cost --}}
@php($money = fn ($r) => view('mktplan::plans._money', ['range' => $r])->render())
@php($PR = \App\Modules\MktPlan\Support\Pricing::class)
<div class="grid gap-3 sm:grid-cols-3 mb-5">
    <div class="card p-4"><p class="text-xs text-ink-3">Sản xuất nội dung ({{ $plan->months }} tháng)</p><p class="mt-1 text-lg font-semibold">{!! $money($cost['production']) !!}</p></div>
    <div class="card p-4"><p class="text-xs text-ink-3">Quảng cáo{{ $cost['ads']['mode'] === 'fixed' ? ' ('.$plan->months.' tháng)' : ' (theo chiến dịch)' }}</p><p class="mt-1 text-lg font-semibold">{!! $money($cost['ads']['total']) !!}</p></div>
    <div class="card p-4"><p class="text-xs text-ink-3">Tổng</p><p class="mt-1 text-lg font-semibold text-accent">{!! $money($cost['total']) !!}</p></div>
</div>

@if ($cost['warnings'])
    <div class="mb-5 rounded-md px-3 py-2.5 text-[13px] bg-warning-soft space-y-1">
        @foreach ($cost['warnings'] as $w)<p class="flex items-start gap-2"><i class="ti ti-alert-triangle text-warning mt-0.5"></i>{{ $w }}</p>@endforeach
    </div>
@endif

<section class="card mb-5 print-block">
    <h2 class="px-4 pt-4 pb-2 font-semibold text-[15px]">Sản xuất nội dung theo tháng</h2>
    <div class="overflow-x-auto">
        <table class="table">
            <thead><tr><th>Tháng</th><th>Hạng mục</th><th class="text-right">Chi phí</th></tr></thead>
            <tbody>
                @foreach ($cost['months'] as $m)
                    <tr>
                        <td class="whitespace-nowrap align-top">{{ $m['label'] }}<span class="block text-xs text-ink-3">{{ $m['from_calendar'] ? 'theo lịch đã tạo' : 'ước theo nhịp đăng' }}</span></td>
                        <td class="text-[12px] text-ink-2">
                            @foreach ($m['lines'] as $l){{ $l['qty'] }} × {{ $l['name'] }}@if ($l['low'] === null) <span class="text-warning">(chưa có giá)</span>@endif{{ $loop->last ? '' : ' · ' }}@endforeach
                        </td>
                        <td class="text-right whitespace-nowrap align-top">{!! $money($m) !!}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="card print-block">
    <h2 class="px-4 pt-4 pb-1 font-semibold text-[15px]">Quảng cáo</h2>
    @if ($cost['ads']['mode'] === 'fixed')
        <p class="px-4 pb-2 text-[13px] text-ink-2">Ngân sách {{ number_format((int) $plan->monthly_budget, 0, ',', '.') }} đ/tháng − sản xuất ≈ {{ number_format($cost['ads']['monthly'], 0, ',', '.') }} đ/tháng cho quảng cáo, chia theo kênh và phễu (Nhận biết 50% · Lưu lượng 30% · Lead 20%). Kết quả ước theo benchmark thấp – cao.</p>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Kênh</th><th>Mục tiêu</th><th class="text-right">Mỗi tháng</th><th class="text-right">Cả kế hoạch</th><th class="text-right">Kết quả ước tính</th></tr></thead>
                <tbody>
                    @foreach ($cost['ads']['rows'] as $r)
                        <tr>
                            <td>{{ $PR::CHANNELS[$r['channel']] ?? $r['channel'] }}</td>
                            <td>{{ $PR::OBJECTIVES[$r['objective']] ?? $r['objective'] }}</td>
                            <td class="text-right num">{{ number_format($r['monthly'], 0, ',', '.') }}</td>
                            <td class="text-right num">{{ number_format($r['amount'], 0, ',', '.') }}</td>
                            <td class="text-right num whitespace-nowrap">@if ($r['estimate']){{ number_format($r['estimate']['low'], 0, ',', '.') }} – {{ number_format($r['estimate']['high'], 0, ',', '.') }} {{ mb_strtolower($r['metric']) }}@else<span class="text-ink-3">chưa có benchmark</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="px-4 pb-2 text-[13px] text-ink-2">Tính theo từng chiến dịch: có lead mục tiêu thì lead × CPL (benchmark thấp – cao), không thì theo ngân sách nhập ở chiến dịch.</p>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Chiến dịch</th><th>Cách tính</th><th class="text-right">Chi phí</th><th class="text-right">Kết quả ước tính</th></tr></thead>
                <tbody>
                    @forelse ($cost['ads']['rows'] as $r)
                        <tr>
                            <td>{{ $r['campaign'] }}</td>
                            <td class="text-ink-2">{{ $r['basis'] }}</td>
                            <td class="text-right whitespace-nowrap">{!! $money($r) !!}</td>
                            <td class="text-right num whitespace-nowrap">@if (! empty($r['estimate'])){{ number_format($r['estimate']['low'], 0, ',', '.') }} – {{ number_format($r['estimate']['high'], 0, ',', '.') }}@else — @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-ink-3">Chưa có chiến dịch nào có ngân sách hoặc lead mục tiêu.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</section>
<p class="mt-3 text-xs text-ink-3">Mọi con số là ước tính, tính bằng bảng đơn giá và benchmark ở Cài đặt → Plan Marketing (không do AI đưa ra).</p>
