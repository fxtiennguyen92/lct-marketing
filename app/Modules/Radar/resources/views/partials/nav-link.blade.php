{{-- Thanh menu trên: khu vực vận hành Radar (chỉ quản trị viên). Radar của từng công ty nằm ở menu trái của khu vực công ty. --}}
@if (\App\Modules\Radar\Support\RadarAccess::canOperate(auth()->user()))
    <a href="{{ route('radar.admin.overview') }}" class="nav-link" @if(request()->routeIs('radar.admin.*')) aria-current="page" @endif><i class="ti ti-radar"></i>Radar</a>
@endif
