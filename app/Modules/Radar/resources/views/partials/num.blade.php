@php($v = $value ?? null)
@if ($v === null || $v === '')<span class="text-ink-3">—</span>@elseif (is_numeric($v)){{ abs((float) $v) >= 1000 ? number_format((float) $v, 0, ',', '.') : rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',') }}@else{{ \Illuminate\Support\Str::limit((string) $v, 80) }}@endif
