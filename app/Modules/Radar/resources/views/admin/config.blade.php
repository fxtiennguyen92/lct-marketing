@extends('radar::admin.layout', ['title' => 'Cấu hình'])
@section('radar')
<div class="grid xl:grid-cols-2 gap-5">
    <section class="card overflow-x-auto xl:col-span-2">
        <header class="px-4 py-3 border-b border-line">
            <h2 class="font-semibold text-[14px]">Công ty</h2>
            <p class="text-xs text-ink-2">Bật Radar cho công ty nào thì radar mới chấm điểm, tạo ý tưởng và kế hoạch cho công ty đó. Khách chỉ thấy khi RADAR_CUSTOMER_ACCESS=true (hiện: {{ config('radar.customer_access') ? 'bật' : 'tắt' }}).</p>
        </header>
        <table class="table">
            <thead><tr><th>Công ty</th><th>Radar</th><th>Ngành</th><th>Ngách</th><th></th></tr></thead>
            <tbody>
            @foreach ($companies as $c)
                @php($p = $profiles[$c->id] ?? null)
                <tr>
                    <td class="font-medium"><span class="inline-flex items-center gap-2"><x-company-logo :company="$c" :size="20" />{{ $c->name }}</span></td>
                    <td>
                        <form method="POST" action="{{ route('radar.admin.companies.module', $c) }}">@csrf
                            <button class="badge {{ isset($enabled[$c->id]) ? 'badge-success' : '' }} cursor-pointer" title="Bấm để {{ isset($enabled[$c->id]) ? 'tắt' : 'bật' }}">{{ isset($enabled[$c->id]) ? 'Đang bật' : 'Đang tắt' }}</button>
                        </form>
                    </td>
                    <td class="text-[13px] text-ink-2">{{ $p?->industry?->name ?? '—' }}</td>
                    <td class="text-[13px] text-ink-2">{{ $p?->niche ?? '—' }}</td>
                    <td class="text-right whitespace-nowrap">
                        <a href="{{ route('radar.admin.companies.edit', $c) }}" class="btn btn-ghost btn-sm">Hồ sơ, đối thủ, nguồn</a>
                        <form method="POST" action="{{ route('companies.switch', $c) }}" class="inline">@csrf<button class="btn btn-ghost btn-sm">Chọn công ty này</button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>

    <section class="card overflow-x-auto">
        <header class="px-4 py-3 border-b border-line">
            <h2 class="font-semibold text-[14px]">Template ngành</h2>
            <p class="text-xs text-ink-2">Làm một lần, dùng cho mọi công ty cùng ngành: từ khoá, hashtag, lịch mùa vụ, từ cấm.</p>
        </header>
        <table class="table">
            <thead><tr><th>Ngành</th><th class="text-right">Công ty</th><th class="text-right">Nguồn</th><th></th></tr></thead>
            <tbody>
            @forelse ($industries as $i)
                <tr class="{{ $i->is_active ? '' : 'opacity-50' }}">
                    <td class="font-medium">{{ $i->name }} <span class="text-xs text-ink-3">{{ $i->slug }}</span></td>
                    <td class="text-right num">{{ $i->profiles_count }}</td>
                    <td class="text-right num">{{ $i->sources_count }}</td>
                    <td class="text-right"><a href="{{ route('radar.admin.industries.edit', $i) }}" class="btn btn-ghost btn-sm">Sửa</a></td>
                </tr>
            @empty
                <tr><td colspan="4" class="text-center text-ink-2 py-5 text-[13px]">Chưa có ngành. Chạy <code>php artisan db:seed --class="App\Modules\Radar\Database\RadarSeeder"</code> để có sẵn 3 ngành mẫu, hoặc thêm bên dưới.</td></tr>
            @endforelse
            </tbody>
        </table>
        <form method="POST" action="{{ route('radar.admin.industries.store') }}" class="p-4 border-t border-line flex gap-2 items-end">
            @csrf
            <div class="flex-1"><label class="label">Thêm ngành</label><input class="input" name="name" required placeholder="Mỹ phẩm, F&B, Thời trang…"></div>
            <button class="btn">Thêm</button>
        </form>
    </section>

    <section class="card">
        <header class="px-4 py-3 border-b border-line"><h2 class="font-semibold text-[14px]">AI và kết nối radar</h2></header>
        <div class="p-4 space-y-4 text-[13px]">
            <div class="flex items-center gap-2">Khoá chung với radar (RADAR_SECRET):
                @if ($secretSet)<span class="badge badge-success">Đã đặt</span>@else<span class="badge badge-danger">Chưa đặt — /radar-api đang tắt</span>@endif</div>
            <p class="text-ink-2">Đặt <code>RADAR_SECRET</code> trong file .env của web, và cùng giá trị đó trong file .env của radar. Tạo chuỗi ngẫu nhiên: <code>php -r "echo bin2hex(random_bytes(32));"</code></p>
            <form method="POST" action="{{ route('radar.admin.config.settings') }}" class="space-y-2">
                @csrf
                <label class="label" for="anthropic_key">API key Anthropic (cho viết lại ý tưởng và trang Thử nghiệm)
                    @if ($hasKey)<span class="badge badge-success ml-1">{{ $keyFromEnv ? 'Đang dùng ANTHROPIC_API_KEY trong .env' : 'Đã lưu' }}</span>@endif</label>
                <div class="flex gap-2">
                    <x-password-input id="anthropic_key" name="anthropic_key" class="font-mono text-xs" autocomplete="off" placeholder="{{ $hasKey ? '•••••••• (nhập để thay)' : 'sk-ant-…' }}" />
                    <button class="btn shrink-0">Lưu</button>
                </div>
                <p class="help">Mã hoá trước khi lưu. Model: nhanh <code>{{ config('radar.ai.models.fast') }}</code>, viết <code>{{ config('radar.ai.models.writer') }}</code> (đổi bằng RADAR_MODEL_FAST / RADAR_MODEL_WRITER).</p>
            </form>
            @if ($hasKey && ! $keyFromEnv)
                <form method="POST" action="{{ route('radar.admin.config.settings') }}">@csrf<input type="hidden" name="remove_key" value="1"><button class="btn btn-ghost btn-danger btn-sm"><i class="ti ti-trash"></i>Xoá key</button></form>
            @endif
        </div>
    </section>

    <section class="card xl:col-span-2">
        <header class="px-4 py-3 border-b border-line">
            <h2 class="font-semibold text-[14px]">Nguồn cấp hệ thống</h2>
            <p class="text-xs text-ink-2">Áp dụng cho mọi ngành, mọi công ty (ví dụ RSS báo lớn). Nguồn riêng của ngành và của công ty thêm ở trang sửa ngành / hồ sơ công ty.</p>
        </header>
        @include('radar::admin.partials-sources', ['sources' => $systemSources])
    </section>
</div>
@endsection
