@extends('layouts.app', ['title' => 'Cấu hình AI · Check SEO'])
@section('content')
<div class="max-w-4xl">
    <a href="{{ route('seocheck.staff.index') }}" class="text-[13px] text-ink-2 hover:text-ink"><i class="ti ti-arrow-left"></i> Check SEO</a>
    <h1 class="mt-2 text-xl font-semibold tracking-tight">Cấu hình AI</h1>
    <p class="text-[13px] text-ink-2 mt-0.5 mb-5">Gemini dùng để chấm nội dung và kiểm tra độ hiện diện trên Google AI. Chỉ Quản trị và Quản lý dùng được phần này.</p>

    @include('partials.flash')

    <form method="POST" action="{{ route('seocheck.admin.config.update') }}" class="card p-5 space-y-5">
        @csrf
        <div>
            <label class="label" for="api_key">API key Gemini (Google AI Studio)</label>
            <x-password-input name="api_key" id="api_key" autocomplete="off" placeholder="{{ $keyHint ? 'Đã lưu '.$keyHint.'. Nhập key mới để thay' : 'Dán API key' }}" />
            <p class="help">
                Lấy key ở aistudio.google.com → API keys. Key được lưu mã hoá trong database.
                Phần kiểm tra độ hiện diện cần key ở <span class="font-medium">gói trả phí</span> (tìm kiếm Google không có ở gói miễn phí).
                @if ($keyFromEnv) Đang dùng key trong .env (GEMINI_API_KEY). @endif
            </p>
            @if ($keyHint && ! $keyFromEnv)
                <label class="mt-2 inline-flex items-center gap-2 text-[13px] text-ink-2"><input type="checkbox" name="remove_key" value="1"> Xoá key đã lưu</label>
            @endif
        </div>
        <div class="max-w-xs">
            <label class="label" for="budget">Trần chi phí mỗi ngày (USD)</label>
            <input id="budget" name="budget" type="number" step="0.5" min="0" max="500" class="input" value="{{ old('budget', $budget) }}" required>
            <p class="help">Vượt trần thì phần AI tạm dừng đến hôm sau.</p>
        </div>
        <p class="text-[13px] text-ink-2">Model: chấm nội dung và hỏi có tìm kiếm dùng <code>{{ $models['grade'] }}</code>, đặt câu hỏi dùng <code>{{ $models['lite'] }}</code> (đổi bằng SEOCHECK_GEMINI_MODEL, SEOCHECK_GEMINI_LITE_MODEL trong .env).</p>
        <button class="btn btn-primary">Lưu cấu hình</button>
    </form>

    <section class="mt-6 grid gap-3 sm:grid-cols-3">
        <div class="card p-4"><p class="text-xs text-ink-3">Hôm nay</p><p class="mt-1 text-lg font-semibold">{{ number_format($spentToday, 3) }} USD</p></div>
        <div class="card p-4"><p class="text-xs text-ink-3">Tháng này</p><p class="mt-1 text-lg font-semibold">{{ number_format($spentMonth, 3) }} USD</p></div>
        <div class="card p-4"><p class="text-xs text-ink-3">Lượt tìm kiếm Google tháng này</p><p class="mt-1 text-lg font-semibold">{{ number_format($searchesMonth) }}</p></div>
    </section>
    <p class="mt-2 text-xs text-ink-3">Chi phí ước tính theo bảng giá trong cấu hình, tính cả phí tìm kiếm Google sau phần miễn phí, nên có thể cao hơn hoá đơn thật.</p>

    <section class="card mt-6 overflow-x-auto">
        <h2 class="px-5 pt-4 pb-2 font-semibold">Nhật ký gọi AI (50 lần gần nhất)</h2>
        <table class="table">
            <thead><tr><th>Lúc</th><th>Việc</th><th>Link</th><th>Model</th><th>Token vào/ra</th><th>Tìm kiếm</th><th>Chi phí</th><th>Người chạy</th></tr></thead>
            <tbody>
                @forelse ($calls as $call)
                    <tr>
                        <td class="whitespace-nowrap text-ink-3">{{ $call->created_at->timezone(config('app.timezone'))->format('H:i d/m') }}</td>
                        <td>{{ $call->purpose }} @if ($call->status !== 'ok')<span class="badge badge-danger" title="{{ $call->error }}">lỗi</span>@endif</td>
                        <td class="max-w-[220px] truncate">@if ($call->check)<a class="text-accent hover:underline" href="{{ route('seocheck.staff.show', $call->check) }}">{{ $call->check->host }}</a>@endif</td>
                        <td class="whitespace-nowrap">{{ $call->model }}</td>
                        <td class="tabular-nums">{{ number_format($call->input_tokens) }}/{{ number_format($call->output_tokens) }}</td>
                        <td class="tabular-nums">{{ $call->search_queries ?: '' }}</td>
                        <td class="tabular-nums">{{ $call->cost_usd !== null ? number_format($call->cost_usd, 4) : '–' }}</td>
                        <td>{{ $call->user?->name }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-ink-3">Chưa có lần gọi nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>
@endsection
