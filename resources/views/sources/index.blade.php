@extends('layouts.app', ['title' => 'Nguồn dữ liệu'])
@section('content')
@use('App\Enums\Provider')
@php
    $groups = [
        'google' => ['label' => 'Google', 'icon' => 'ti-brand-google', 'providers' => [Provider::Ga4, Provider::Gsc],
            'shared' => $serviceAccountEmail ? 'Service Account '.$serviceAccountEmail : null,
            'missing' => 'Thêm email service account làm Người xem (Viewer) trong GA4 và làm người dùng trong Search Console, rồi bấm "Làm mới danh sách".'],
        'google_ads' => ['label' => 'Google Ads', 'icon' => 'ti-ad-2', 'providers' => [Provider::GoogleAds],
            'shared' => $serviceAccountEmail ? 'Service Account '.$serviceAccountEmail : null,
            'missing' => 'Chọn "Qua GA4" nếu GA4 của khách đã liên kết Google Ads (cần chọn GA4 ở trên trước). Hoặc làm theo các bước bên dưới để đọc trực tiếp qua Google Ads API.'],
        'facebook' => ['label' => 'Meta', 'icon' => 'ti-brand-meta', 'providers' => [Provider::Facebook, Provider::Instagram],
            'shared' => $hasSystemToken ? 'System User token của Business Manager' : null,
            'missing' => 'Gán Page của khách cho System User trong Business Settings, rồi bấm "Làm mới danh sách". Instagram được nhận tự động nếu Page đã liên kết tài khoản Instagram Business hoặc Creator.'],
    ];
    // Trái: Google (GA4, Search Console, Google Ads) · Phải: Meta
    $columns = [['google', 'google_ads'], ['facebook']];
@endphp
<div class="max-w-6xl">
    <div class="flex flex-wrap items-end gap-3 mb-5">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">Nguồn dữ liệu</h1>
            <p class="text-[13px] text-ink-2 mt-0.5">{{ $company->name }} · Đồng bộ 6 lần mỗi ngày, lưu lại để xem lịch sử. Khách hàng chỉ xem dashboard, không cần kết nối gì.</p>
        </div>
        <div class="ml-auto flex gap-2">
            <a href="{{ route('guide') }}" class="btn btn-ghost"><i class="ti ti-book"></i>Hướng dẫn</a>
            <a href="{{ route('sources.index', ['refresh' => 1]) }}" class="btn"><i class="ti ti-refresh"></i>Làm mới danh sách</a>
        </div>
    </div>

    @include('partials.flash')

    <div class="grid gap-6 lg:grid-cols-2 items-start">
    @foreach ($columns as $column)
    <div class="space-y-6 min-w-0">
    @foreach ($column as $key)
        @php($g = $groups[$key])
        @php($conn = $connections[$key])
        @php($usable = $conn || $g['shared'])
        <section class="card">
            <header class="flex flex-wrap items-center gap-3 px-5 py-4 border-b border-line">
                <span class="w-9 h-9 rounded-md bg-surface-3 flex items-center justify-center"><i class="ti {{ $g['icon'] }} text-lg"></i></span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold">{{ $g['label'] }}</h2>
                    <p class="text-xs text-ink-2 truncate">
                        @if ($conn)
                            Token riêng của công ty: {{ $conn->account_name ?? $conn->account_id }}
                        @elseif ($g['shared'])
                            Kết nối chung: {{ $g['shared'] }}
                        @else
                            Chưa có kết nối
                        @endif
                    </p>
                </div>
                @if (! $usable && auth()->user()->isAdmin())
                    <a href="{{ route('admin.settings') }}" class="btn btn-primary"><i class="ti ti-settings"></i>Cấu hình kết nối chung</a>
                @endif
            </header>
            @if ($usable && ! $conn)
                <p class="px-5 pt-3 text-xs text-ink-3">Không thấy tài khoản cần chọn? {{ $g['missing'] }}</p>
            @elseif (! $usable)
                <p class="px-5 pt-3 text-xs text-ink-3">Chưa cấu hình kết nối chung ({{ $key === 'facebook' ? 'System User token' : 'Service Account' }}). {{ auth()->user()->isAdmin() ? '' : 'Liên hệ quản trị viên.' }}</p>
            @endif

            <div class="divide-y divide-line">
            @foreach ($g['providers'] as $provider)
                @php($source = $sources[$provider->value])
                @php($status = $source?->status)
                <div id="{{ $provider->value }}" class="px-5 py-4" x-data="sourceTest('{{ route('sources.test', $provider->value) }}')">
                    <div class="flex flex-wrap items-center gap-2 mb-3">
                        <i class="ti {{ $provider->icon() }} text-ink-2"></i>
                        <h3 class="font-medium">{{ $provider->label() }}</h3>
                        <span class="badge badge-{{ $status?->tone() ?? 'neutral' }}" x-show="!result">{{ $status?->label() ?? 'Chưa kết nối' }}</span>
                        <span class="badge" :class="result?.ok ? 'badge-success' : 'badge-danger'" x-show="result" x-cloak x-text="result?.label"></span>
                        @if ($source?->last_synced_at)
                            <span class="text-xs text-ink-3">Đồng bộ {{ $source->last_synced_at->diffForHumans() }}</span>
                        @endif
                    </div>

                    @if ($provider === Provider::Instagram)
                        <p class="text-[13px] {{ $source?->external_id ? '' : 'text-ink-2' }}">
                            {{ $source?->name ?? ($source?->last_error ?? 'Chọn Facebook Page ở trên, hệ thống sẽ tự kiểm tra tài khoản Instagram liên kết.') }}
                        </p>
                    @elseif ($usable)
                        <form method="POST" action="{{ route('sources.update', $provider->value) }}" class="flex flex-col sm:flex-row gap-2">
                            @csrf @method('PUT')
                            <select name="external_id" class="select sm:max-w-md" required aria-label="Chọn tài khoản {{ $provider->label() }}">
                                <option value="">— Chọn {{ match ($provider) { Provider::Ga4 => 'property', Provider::Gsc => 'site', Provider::GoogleAds => 'tài khoản quảng cáo', default => 'Page' } }} —</option>
                                @foreach ($options[$provider->value] as $opt)
                                    <option value="{{ $opt['id'] }}" @selected($source?->external_id === $opt['id'])>{{ $opt['name'] }}</option>
                                @endforeach
                            </select>
                            <button class="btn shrink-0">Lưu và kiểm tra</button>
                        </form>
                        @isset($optionErrors[$provider->value])
                            <p class="text-xs text-danger mt-1.5">{{ $optionErrors[$provider->value] }}</p>
                        @endisset
                    @else
                        <p class="text-[13px] text-ink-2">Cần kết nối chung hoặc kết nối riêng để chọn tài khoản.</p>
                    @endif

                    @if ($source?->last_error && ! $source->isReady() && $provider !== Provider::Instagram)
                        <p class="text-xs text-danger mt-2" x-show="!result">{{ $source->last_error }}</p>
                    @endif
                    <p class="text-xs mt-2" :class="result?.ok ? 'text-ink-2' : 'text-danger'" x-show="result" x-cloak x-text="result?.message"></p>

                    @if ($source)
                        <div class="flex flex-wrap gap-2 mt-3">
                            <button type="button" class="btn btn-sm" @click="run()" :disabled="testing">
                                <i class="ti" :class="testing ? 'ti-loader-2 animate-spin' : 'ti-plug-connected'"></i>
                                <span x-text="testing ? 'Đang kiểm tra…' : 'Kiểm tra kết nối'"></span>
                            </button>
                            @if ($source->external_id)
                                <form method="POST" action="{{ route('sources.sync', $provider->value) }}">@csrf
                                    <button class="btn btn-sm"><i class="ti ti-refresh"></i>Đồng bộ ngay</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('sources.destroy', $provider->value) }}" class="ml-auto" onsubmit="return confirm('Xoá nguồn này và TOÀN BỘ số liệu đã lưu của nó?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-ghost btn-danger"><i class="ti ti-trash"></i>Xoá nguồn</button>
                            </form>
                        </div>

                        @if (($runs[$provider->value] ?? collect())->isNotEmpty())
                            <details class="mt-3 group">
                                <summary class="text-xs text-ink-2 cursor-pointer select-none hover:text-ink">Lịch sử đồng bộ</summary>
                                <table class="table mt-2">
                                    <thead><tr><th>Bắt đầu</th><th>Khoảng</th><th>Kết quả</th><th class="text-right">Dòng</th></tr></thead>
                                    <tbody>
                                    @foreach ($runs[$provider->value] as $run)
                                        <tr>
                                            <td class="num whitespace-nowrap">{{ $run->started_at->format('d/m H:i') }}</td>
                                            <td class="num whitespace-nowrap">{{ $run->from_date->format('d/m') }}–{{ $run->to_date->format('d/m') }}</td>
                                            <td>
                                                <span class="badge {{ ['success' => 'badge-success', 'partial' => 'badge-warning', 'failed' => 'badge-danger'][$run->status] ?? '' }}" @if($run->error) title="{{ $run->error }}" @endif>
                                                    {{ ['success' => 'Thành công', 'partial' => 'Một phần', 'failed' => 'Thất bại', 'running' => 'Đang chạy'][$run->status] ?? $run->status }}
                                                </span>
                                            </td>
                                            <td class="text-right num">{{ number_format($run->rows, 0, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </details>
                        @endif
                    @endif
                </div>
            @endforeach
            </div>

            @if ($key === 'google_ads')
                <details class="border-t border-line px-5 py-3" @if (! $sources['google_ads']?->isReady()) open @endif>
                    <summary class="text-[13px] text-ink-2 cursor-pointer select-none hover:text-ink">Cách kết nối Google Ads</summary>
                    <p class="mt-3 text-[13px] font-medium">Cách 1: qua GA4 (không cần xin quyền Google Ads API)</p>
                    <ol class="mt-2 list-decimal pl-5 space-y-2 text-[13px] text-ink-2">
                        <li>Trong GA4 của khách: <b class="text-ink font-medium">Quản trị (Admin) → Đường liên kết sản phẩm (Product links) → Liên kết với Google Ads (Google Ads links) → Liên kết (Link)</b>, chọn tài khoản Ads (hoặc MCC), giữ <b class="text-ink font-medium">Bật tuỳ chọn tự động gắn thẻ (Enable auto-tagging)</b> → <b class="text-ink font-medium">Gửi (Submit)</b>.</li>
                        <li>Chọn GA4 của công ty ở thẻ Google bên trên (nếu chưa).</li>
                        <li>Ở đây chọn <b class="text-ink font-medium">"Qua GA4: …"</b> → <b class="text-ink font-medium">Lưu và kiểm tra</b>. Kiểm tra thành công khi thấy số chiến dịch, chi phí và lượt click 30 ngày qua. Google cần tới 48 giờ sau khi liên kết mới có số.</li>
                    </ol>
                    <p class="help mt-2">Qua GA4: chuyển đổi là key event của GA4 trong các phiên đến từ Google Ads, có thể lệch với số chuyển đổi trong Google Ads.</p>
                    <p class="mt-4 text-[13px] font-medium">Cách 2: đọc trực tiếp qua Google Ads API (số liệu khớp Google Ads)</p>
                    <ol class="mt-2 list-decimal pl-5 space-y-2 text-[13px] text-ink-2">
                        <li>Trong Google Cloud project của Service Account, bật <b class="text-ink font-medium">Google Ads API</b> (API và dịch vụ (APIs &amp; Services) → Thư viện (Library)).</li>
                        <li>Ở trang Google Ads API của project, xin quyền <b class="text-ink font-medium">Explorer</b>: mặc định chỉ có quyền Test, chưa đọc được tài khoản thật. Explorer đủ cho báo cáo. Không cần developer token.</li>
                        <li>Trong Google Ads, vào <b class="text-ink font-medium">Quản trị (Admin) → Quyền truy cập và bảo mật (Access and security)</b>, thêm email
                            @if ($serviceAccountEmail)<code class="font-mono text-xs bg-surface-2 rounded px-1 py-0.5 break-all">{{ $serviceAccountEmail }}</code>@else của Service Account @endif
                            với quyền <b class="text-ink font-medium">Chỉ đọc (Read only)</b>. Thêm ở tài khoản quản lý (MCC) một lần thì đọc được mọi tài khoản con.</li>
                        <li>Bấm <b class="text-ink font-medium">Làm mới danh sách</b> rồi chọn tài khoản ở trên. Tài khoản đi qua MCC có ghi "— MCC xxx-xxx-xxxx".</li>
                    </ol>
                    <p class="help mt-2">Số liệu lấy về: chi phí, hiển thị, click, chuyển đổi và giá trị chuyển đổi theo ngày; tách theo chiến dịch, loại chiến dịch, thiết bị và từ khoá tìm kiếm. Chuyển đổi của 14 ngày gần nhất được cập nhật lại mỗi lần đồng bộ vì Google còn ghi nhận muộn.</p>
                </details>
            @endif

            @if ($key === 'facebook')
                <details class="border-t border-line px-5 py-3" @if ($conn) open @endif>
                    <summary class="text-[13px] text-ink-2 cursor-pointer select-none hover:text-ink">Token Meta riêng cho công ty này (tuỳ chọn)</summary>
                    <div class="mt-3 space-y-3 text-[13px]">
                        <p class="text-ink-2">Dùng khi Page của khách không gán được cho System User chung. Token riêng được ưu tiên hơn token chung. Có hai trường hợp:</p>
                        <ul class="list-disc pl-5 text-ink-2 space-y-1">
                            <li><b class="text-ink font-medium">Page nằm ở Business Manager khác</b> mà bạn có quyền: dán System User token của Business đó.</li>
                            <li><b class="text-ink font-medium">Không duyệt được yêu cầu từ doanh nghiệp</b> (khách chỉ quản trị Page, không liên lạc được người giữ doanh nghiệp): khách thêm tài khoản Facebook của bạn vào Page, rồi dán token cá nhân của bạn.
                                <a href="{{ route('guide') }}#token-rieng" class="text-accent hover:underline">Xem hướng dẫn</a></li>
                        </ul>
                        @if ($conn)
                            @php($tokenType = $conn->scopes['type'] ?? null)
                            <div class="rounded-md bg-surface-2 p-3 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span>Đang dùng token riêng: <b class="font-medium">{{ $conn->account_name }}</b></span>
                                    @if ($tokenType)<span class="badge">{{ ['USER' => 'Token cá nhân', 'SYSTEM_USER' => 'System User', 'PAGE' => 'Token của Page'][$tokenType] ?? $tokenType }}</span>@endif
                                    <form method="POST" action="{{ route('connections.destroy') }}" class="ml-auto" onsubmit="return confirm('Bỏ token riêng và quay về dùng token chung?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-ghost"><i class="ti ti-unlink"></i>Bỏ token riêng</button>
                                    </form>
                                </div>
                                @if ($conn->expires_at)
                                    <p class="{{ $conn->expires_at->isPast() ? 'text-warning' : 'text-ink-2' }}">
                                        Token gốc {{ $conn->expires_at->isPast() ? 'đã hết hạn' : 'hết hạn' }} ngày {{ $conn->expires_at->format('d/m/Y') }}.
                                        Việc đồng bộ vẫn chạy vì dùng token của Page (không hết hạn). Chỉ cần token mới khi chọn lại Page hoặc khi Meta báo lỗi quyền.
                                    </p>
                                @else
                                    <p class="text-ink-2">Token không hết hạn.</p>
                                @endif
                            </div>
                        @endif
                        <form method="POST" action="{{ route('connections.token') }}" class="flex flex-col sm:flex-row gap-2" x-data="busyForm" @submit="submit($event)" :class="busy && 'is-busy'">
                            @csrf
                            <input name="token" class="input font-mono text-xs sm:max-w-md" placeholder="Dán System User token hoặc token cá nhân (EAA…)" required autocomplete="off">
                            <x-submit-button class="shrink-0 btn" busy-label="Đang kiểm tra…">Lưu token riêng</x-submit-button>
                        </form>
                        <p class="help">Token được kiểm tra loại, hạn dùng và quyền với Meta rồi mã hoá trước khi lưu. Token cá nhân ngắn hạn được tự đổi sang dài hạn nếu đã nhập App ID / App Secret ở Cài đặt.</p>
                    </div>
                </details>
            @endif
        </section>
    @endforeach
    </div>
    @endforeach
    </div>
</div>
@endsection
