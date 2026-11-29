@props(['company', 'size' => 24])
{{-- Logo công ty; chưa có thì hiện chữ cái đầu. Ở giao diện tối có viền sáng mảnh để logo nền tối vẫn thấy rõ. --}}
@if ($company?->logoUrl())
    <img src="{{ $company->logoUrl() }}" alt="" width="{{ $size }}" height="{{ $size }}" loading="lazy"
         {{ $attributes->merge(['class' => 'company-logo shrink-0']) }} style="width: {{ $size }}px; height: {{ $size }}px">
@else
    <span {{ $attributes->merge(['class' => 'company-logo company-logo-initials shrink-0']) }}
          style="width: {{ $size }}px; height: {{ $size }}px; font-size: {{ max(9, round($size * 0.4)) }}px" aria-hidden="true">{{ $company?->initials() }}</span>
@endif
