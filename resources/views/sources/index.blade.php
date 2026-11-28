@extends('layouts.app', ['title' => 'Nguồn dữ liệu'])
@section('content')
@use('App\Enums\Provider')
@php
    $groups = [
        'google' => ['label' => 'Google', 'icon' => 'ti-brand-google', 'providers' => [Provider::Ga4, Provider::Gsc],
            'hint' => 'Một lần đăng nhập Google dùng cho cả GA4 và Search Console. Tài khoản cần quyền Viewer trên property GA4 và quyền đọc trên site Search Console.'],
        'facebook' => ['label' => 'Meta', 'icon' => 'ti-brand-meta', 'providers' => [Provider::Facebook, Provider::Instagram],
            'hint' => 'Đăng nhập bằng tài khoản quản trị Page. Instagram được nhận tự động nếu Page đã liên kết tài khoản Instagram Business hoặc Creator. Facebook dùng tài khoản đang đăng nhập trên trình duyệt: muốn kết nối tài khoản Facebook khác, hãy đăng xuất facebook.com trước (hoặc dùng cửa sổ ẩn danh).'],
    ];
@endphp
<div class="max-w-4xl">
    <h1 class="text-xl font-semibold tracking-tight">Nguồn dữ liệu</h1>
    <p class="text-[13px] text-ink-2 mt-0.5 mb-5">{{ $company->name }} · Dữ liệu được đồng bộ 6 lần mỗi ngày và lưu lại để xem lịch sử.</p>

    @include('partials.flash')

    <div class="space-y-6">
    @foreach ($groups as $key => $g)
        @php($conn = $connections[$key])
        <section class="card">
            <header class="flex flex-wrap items-center gap-3 px-5 py-4 border-b border-line">
                <span class="w-9 h-9 rounded-md bg-surface-3 flex items-center justify-center"><i class="ti {{ $g['icon'] }} text-lg"></i></span>
                <div class="min-w-0">
                    <h2 class="font-semibold">{{ $g['label'] }}</h2>
                    <p class="text-xs text-ink-2 truncate">
                        @if ($conn) Đã đăng nhập: {{ $conn->account_name ?? $conn->account_id }} @else Chưa đăng nhập @endif
                    </p>
                </div>
                <div class="ml-auto flex gap-2">
                    <a href="{{ route('connections.redirect', $key) }}" class="btn {{ $conn ? '' : 'btn-primary' }}">
                        <i class="ti ti-login-2"></i>{{ $conn ? 'Đăng nhập lại' : 'Đăng nhập '.$g['label'] }}
                    </a>
                    @if ($conn)
                        <form method="POST" action="{{ route('connections.destroy', $key) }}" onsubmit="return confirm('Ngắt kết nối {{ $g['label'] }}? Dữ liệu đã lưu vẫn được giữ.')">
                            @csrf @method('DELETE')
                            <button class="btn btn-ghost btn-icon" aria-label="Ngắt kết nối" title="Ngắt kết nối"><i class="ti ti-unlink"></i></button>
                        </form>
                    @endif
                </div>
            </header>
            <p class="px-5 pt-3 text-xs text-ink-3">{{ $g['hint'] }}</p>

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
                    @elseif ($conn)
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
                        <p class="text-[13px] text-ink-2">Đăng nhập {{ $g['label'] }} để chọn tài khoản.</p>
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
        </section>
    @endforeach
    </div>
</div>
@endsection
