@extends('layouts.app', ['title' => 'Nguồn dữ liệu'])
@section('content')
@use('App\Enums\Provider')
@php
    $groups = [
        'google' => ['label' => 'Google', 'icon' => 'ti-brand-google', 'providers' => [Provider::Ga4, Provider::Gsc],
            'shared' => $serviceAccountEmail ? 'Service Account '.$serviceAccountEmail : null,
            'missing' => 'Thêm email service account làm Viewer trong GA4 và làm người dùng trong Search Console, rồi bấm "Làm mới danh sách".'],
        'facebook' => ['label' => 'Meta', 'icon' => 'ti-brand-meta', 'providers' => [Provider::Facebook, Provider::Instagram],
            'shared' => $hasSystemToken ? 'System User token của Business Manager' : null,
            'missing' => 'Gán Page của khách cho System User trong Business Settings, rồi bấm "Làm mới danh sách". Instagram được nhận tự động nếu Page đã liên kết tài khoản Instagram Business hoặc Creator.'],
    ];
@endphp
<div class="max-w-4xl">
    <div class="flex flex-wrap items-end gap-3 mb-5">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">Nguồn dữ liệu</h1>
            <p class="text-[13px] text-ink-2 mt-0.5">{{ $company->name }} · Đồng bộ 6 lần mỗi ngày, lưu lại để xem lịch sử. Khách hàng chỉ xem dashboard, không cần kết nối gì.</p>
        </div>
        <a href="{{ route('sources.index', ['refresh' => 1]) }}" class="btn ml-auto"><i class="ti ti-refresh"></i>Làm mới danh sách</a>
    </div>

    @include('partials.flash')

    <div class="space-y-6">
    @foreach ($groups as $key => $g)
        @php($conn = $connections[$key])
        @php($usable = $conn || $g['shared'])
        <section class="card">
            <header class="flex flex-wrap items-center gap-3 px-5 py-4 border-b border-line">
                <span class="w-9 h-9 rounded-md bg-surface-3 flex items-center justify-center"><i class="ti {{ $g['icon'] }} text-lg"></i></span>
                <div class="min-w-0 flex-1">
                    <h2 class="font-semibold">{{ $g['label'] }}</h2>
                    <p class="text-xs text-ink-2 truncate">
                        @if ($conn)
                            Kết nối riêng của công ty: {{ $conn->account_name ?? $conn->account_id }}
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
                <p class="px-5 pt-3 text-xs text-ink-3">Chưa cấu hình kết nối chung ({{ $key === 'google' ? 'Service Account' : 'System User token' }}). {{ auth()->user()->isAdmin() ? '' : 'Liên hệ quản trị viên.' }}</p>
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
                                <option value="">— Chọn {{ $provider === Provider::Ga4 ? 'property' : ($provider === Provider::Gsc ? 'site' : 'Page') }} —</option>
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

            <details class="border-t border-line px-5 py-3 group" @if (! $usable) open @endif>
                <summary class="text-[13px] text-ink-2 cursor-pointer select-none hover:text-ink">Kết nối riêng cho công ty này (tuỳ chọn)</summary>
                <div class="mt-3 space-y-3 text-[13px]">
                    <p class="text-ink-2">Chỉ dùng khi tài khoản của khách không thể cấp quyền cho {{ $key === 'google' ? 'service account' : 'System User chung' }}. Kết nối riêng được ưu tiên hơn kết nối chung.</p>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('connections.redirect', $key) }}" class="btn btn-sm"><i class="ti ti-login-2"></i>Đăng nhập {{ $g['label'] }} riêng</a>
                        @if ($conn)
                            <form method="POST" action="{{ route('connections.destroy', $key) }}" onsubmit="return confirm('Bỏ kết nối riêng và quay về dùng kết nối chung?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-ghost"><i class="ti ti-unlink"></i>Bỏ kết nối riêng</button>
                            </form>
                        @endif
                    </div>
                    @if ($key === 'facebook')
                        <form method="POST" action="{{ route('connections.token') }}" class="flex flex-col sm:flex-row gap-2">
                            @csrf
                            <input name="token" class="input font-mono text-xs sm:max-w-md" placeholder="Dán System User token của Business Manager khác" required>
                            <button class="btn btn-sm shrink-0 h-9">Lưu token riêng</button>
                        </form>
                        <p class="text-xs text-ink-3">Đăng nhập Facebook dùng tài khoản đang mở trên trình duyệt; muốn dùng tài khoản khác, hãy đăng xuất facebook.com trước hoặc dùng cửa sổ ẩn danh.</p>
                    @endif
                </div>
            </details>
        </section>
    @endforeach
    </div>
</div>
@endsection
