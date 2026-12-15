{{-- Khoảng tiền VND: "12,5 – 18 triệu" hoặc một số nếu thấp = cao. Tham số: $range [low, high], $class --}}
@php($fmt = function ($v) {
    if ($v >= 1_000_000_000) return rtrim(rtrim(number_format($v / 1_000_000_000, 2, ',', '.'), '0'), ',').' tỷ';
    if ($v >= 1_000_000) return rtrim(rtrim(number_format($v / 1_000_000, 1, ',', '.'), '0'), ',').' triệu';
    return number_format($v, 0, ',', '.').' đ';
})
<span class="num {{ $class ?? '' }}">@if (($range['high'] ?? 0) <= 0)—@elseif ($range['low'] === $range['high']){{ $fmt($range['low']) }}@else{{ $fmt($range['low']) }} – {{ $fmt($range['high']) }}@endif</span>
