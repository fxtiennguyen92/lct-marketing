{{-- Tiêu đề chung các trang Radar của công ty --}}
<div class="flex flex-wrap items-center gap-3 mb-5">
    <div class="min-w-0">
        <h1 class="text-xl font-semibold tracking-tight flex items-center gap-2.5 min-w-0">
            <x-company-logo :company="$company" :size="30" />
            <span class="truncate">{{ $heading }}</span>
        </h1>
        <p class="text-[13px] text-ink-2 mt-0.5">{{ $sub }}</p>
    </div>
    @if (auth()->user()->isAdmin())
        <div class="ml-auto flex flex-wrap items-center gap-2">
            @unless ($enabled)<span class="badge badge-warning" title="Chỉ quản trị viên thấy trang này">Công ty chưa bật Radar</span>@endunless
            @unless (config('radar.customer_access'))<span class="badge" title="RADAR_CUSTOMER_ACCESS=false">Khách chưa thấy</span>@endunless
            <a href="{{ route('radar.admin.companies.edit', $company) }}" class="btn btn-ghost btn-sm"><i class="ti ti-adjustments"></i>Hồ sơ</a>
        </div>
    @endif
</div>
@include('partials.flash')
