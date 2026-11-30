@extends('layouts.app', ['title' => 'Cài đặt kết nối'])
@section('content')
<div class="max-w-3xl">
    <h1 class="text-xl font-semibold tracking-tight">Cài đặt kết nối</h1>
    <p class="text-[13px] text-ink-2 mt-0.5 mb-5">Kết nối dùng chung cho mọi khách hàng. Cấu hình một lần, sau đó mỗi công ty chỉ cần chọn property, site và Page — không phải đăng nhập.</p>

    @include('partials.flash')

    {{-- Google --}}
    <section class="card mb-6" x-data="sourceTest('{{ route('admin.settings.test', 'google') }}')">
        <header class="flex items-center gap-3 px-5 py-4 border-b border-line">
            <span class="w-9 h-9 rounded-md bg-surface-3 flex items-center justify-center"><i class="ti ti-brand-google text-lg"></i></span>
            <div class="min-w-0">
                <h2 class="font-semibold">Google Service Account</h2>
                <p class="text-xs text-ink-2">GA4 và Search Console của mọi khách hàng</p>
            </div>
            <span class="ml-auto badge {{ $serviceAccountEmail ? 'badge-success' : 'badge-warning' }}">{{ $serviceAccountEmail ? 'Đã cấu hình' : 'Chưa cấu hình' }}</span>
        </header>

        <div class="p-5 space-y-5">
            @if ($serviceAccountEmail)
                <div x-data="{ copied: false }">
                    <span class="label">Email của Service Account</span>
                    <div class="flex gap-2">
                        <input class="input font-mono text-[13px]" value="{{ $serviceAccountEmail }}" readonly @focus="$el.select()">
                        <button type="button" class="btn shrink-0" @click="navigator.clipboard.writeText('{{ $serviceAccountEmail }}'); copied = true; setTimeout(() => copied = false, 1500)">
                            <i class="ti" :class="copied ? 'ti-check' : 'ti-copy'"></i><span x-text="copied ? 'Đã chép' : 'Chép'"></span>
                        </button>
                    </div>
                    @if ($serviceAccountProject)<p class="help">Project: {{ $serviceAccountProject }}</p>@endif
                </div>

                <div class="rounded-md bg-surface-2 p-4 text-[13px] space-y-2">
                    <p class="font-medium">Với mỗi khách hàng mới, thêm email trên vào:</p>
                    <ol class="list-decimal pl-5 space-y-1 text-ink-2">
                        <li><b class="text-ink font-medium">GA4</b>: Admin → Property access management → <i class="ti ti-plus"></i> → dán email → vai trò <b class="text-ink font-medium">Viewer</b>.</li>
                        <li><b class="text-ink font-medium">Search Console</b>: Settings → Users and permissions → Add user → dán email → quyền <b class="text-ink font-medium">Restricted</b>.</li>
                        <li>Vào <b class="text-ink font-medium">Nguồn dữ liệu</b> của công ty đó, chọn property và site trong danh sách.</li>
                    </ol>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="btn" @click="run()" :disabled="testing">
                        <i class="ti" :class="testing ? 'ti-loader-2 animate-spin' : 'ti-plug-connected'"></i><span x-text="testing ? 'Đang kiểm tra…' : 'Kiểm tra'"></span>
                    </button>
                    <form method="POST" action="{{ route('admin.settings.destroy', 'google') }}" class="ml-auto" onsubmit="return confirm('Xoá Service Account? Các công ty đang dùng nó sẽ ngừng đồng bộ Google.')">
                        @csrf @method('DELETE')
                        <button class="btn btn-ghost btn-danger btn-sm"><i class="ti ti-trash"></i>Xoá</button>
                    </form>
                </div>
                <p class="text-[13px]" :class="result?.ok ? 'text-ink-2' : 'text-danger'" x-show="result" x-cloak x-text="result?.message"></p>
            @endif

            <details @if (! $serviceAccountEmail) open @endif class="group">
                <summary class="text-[13px] font-medium cursor-pointer select-none">{{ $serviceAccountEmail ? 'Thay file khoá khác' : 'Tải lên file khoá JSON' }}</summary>
                <div class="mt-3 rounded-md bg-surface-2 p-4 text-[13px] text-ink-2 space-y-1">
                    <p>Cách tạo (làm một lần):</p>
                    <ol class="list-decimal pl-5 space-y-1">
                        <li>Google Cloud Console → tạo hoặc chọn project → <b class="text-ink font-medium">APIs &amp; Services → Library</b>: bật <i>Google Analytics Data API</i>, <i>Google Analytics Admin API</i>, <i>Google Search Console API</i>.</li>
                        <li><b class="text-ink font-medium">IAM &amp; Admin → Service Accounts → Create service account</b> (không cần cấp role).</li>
                        <li>Mở service account → <b class="text-ink font-medium">Keys → Add key → JSON</b> → tải file về.</li>
                    </ol>
                </div>
                <form method="POST" action="{{ route('admin.settings.google') }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                    @csrf
                    <div>
                        <label class="label" for="file">File JSON</label>
                        <input id="file" type="file" name="file" accept=".json,application/json" class="text-[13px]">
                    </div>
                    <div>
                        <label class="label" for="json">Hoặc dán nội dung file</label>
                        <textarea id="json" name="json" rows="4" class="input h-auto py-2 font-mono text-xs" placeholder='{"type": "service_account", "client_email": "...", "private_key": "..."}'></textarea>
                        <p class="help">Khoá được mã hoá trước khi lưu vào database.</p>
                    </div>
                    <button class="btn btn-primary">Lưu Service Account</button>
                </form>
            </details>
        </div>
    </section>

    {{-- Meta --}}
    <section class="card" x-data="sourceTest('{{ route('admin.settings.test', 'meta') }}')">
        <header class="flex items-center gap-3 px-5 py-4 border-b border-line">
            <span class="w-9 h-9 rounded-md bg-surface-3 flex items-center justify-center"><i class="ti ti-brand-meta text-lg"></i></span>
            <div class="min-w-0">
                <h2 class="font-semibold">Meta System User token</h2>
                <p class="text-xs text-ink-2">Facebook Page và Instagram của mọi khách hàng trong Business Manager</p>
            </div>
            <span class="ml-auto badge {{ $hasSystemToken ? 'badge-success' : 'badge-warning' }}">{{ $hasSystemToken ? 'Đã cấu hình' : 'Chưa cấu hình' }}</span>
        </header>

        <div class="p-5 space-y-5">
            @if ($hasSystemToken)
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="btn" @click="run()" :disabled="testing">
                        <i class="ti" :class="testing ? 'ti-loader-2 animate-spin' : 'ti-plug-connected'"></i><span x-text="testing ? 'Đang kiểm tra…' : 'Kiểm tra'"></span>
                    </button>
                    <form method="POST" action="{{ route('admin.settings.destroy', 'meta') }}" class="ml-auto" onsubmit="return confirm('Xoá token Meta chung?')">
                        @csrf @method('DELETE')
                        <button class="btn btn-ghost btn-danger btn-sm"><i class="ti ti-trash"></i>Xoá</button>
                    </form>
                </div>
                <p class="text-[13px]" :class="result?.ok ? 'text-ink-2' : 'text-danger'" x-show="result" x-cloak x-text="result?.message"></p>
                <div class="rounded-md bg-surface-2 p-4 text-[13px] text-ink-2">
                    Khách hàng mới: trong Business Settings, gán Page của khách cho System User (quyền xem Insights). Page sẽ tự xuất hiện trong danh sách chọn ở <b class="text-ink font-medium">Nguồn dữ liệu</b>.
                </div>
            @endif

            <details @if (! $hasSystemToken) open @endif>
                <summary class="text-[13px] font-medium cursor-pointer select-none">{{ $hasSystemToken ? 'Thay token khác' : 'Nhập token' }}</summary>
                <div class="mt-3 rounded-md bg-surface-2 p-4 text-[13px] text-ink-2 space-y-1">
                    <p>Cách tạo (làm một lần; app Meta loại Business gắn với doanh nghiệp của bạn, không cần gửi Meta duyệt):</p>
                    <ol class="list-decimal pl-5 space-y-1">
                        <li><b class="text-ink font-medium">business.facebook.com → Business Settings → Users → System users → Add</b> (vai trò Admin hoặc Employee).</li>
                        <li><b class="text-ink font-medium">Add assets</b>: chọn các Page của khách hàng, bật quyền xem nội dung và Insights.</li>
                        <li><b class="text-ink font-medium">Generate new token</b>: chọn app của bạn, hạn <i>Never</i>, tích các quyền <code>pages_show_list</code>, <code>pages_read_engagement</code>, <code>read_insights</code>, <code>instagram_basic</code>, <code>instagram_manage_insights</code>.</li>
                    </ol>
                </div>
                <form method="POST" action="{{ route('admin.settings.meta') }}" class="mt-3 space-y-3">
                    @csrf
                    <div>
                        <label class="label" for="token">System User token</label>
                        <textarea id="token" name="token" rows="3" class="input h-auto py-2 font-mono text-xs" required placeholder="EAAG…"></textarea>
                        <p class="help">Token được kiểm tra với Meta rồi mã hoá trước khi lưu.</p>
                    </div>
                    <button class="btn btn-primary">Lưu token</button>
                </form>
            </details>
        </div>
    </section>
</div>
@endsection
