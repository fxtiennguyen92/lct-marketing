@php($radarUser = auth()->user())
@if (\App\Modules\Radar\Support\RadarAccess::canOperate($radarUser))
    <a href="{{ route('radar.admin.overview') }}" class="nav-link" @if(request()->routeIs('radar.*')) aria-current="page" @endif><i class="ti ti-radar"></i>Radar</a>
@elseif (isset($currentCompany) && \App\Modules\Radar\Support\RadarAccess::canViewCompany($radarUser, $currentCompany))
    <a href="{{ route('radar.company.show') }}" class="nav-link" @if(request()->routeIs('radar.*')) aria-current="page" @endif><i class="ti ti-radar"></i>Radar</a>
@endif
