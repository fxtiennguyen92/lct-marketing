@extends('layouts.app', ['title' => 'Check SEO'])
@section('content')
<div class="max-w-4xl">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold tracking-tight">Check SEO</h1>
            <p class="text-[13px] text-ink-2 mt-0.5">Kiểm tra kỹ thuật như trang công khai, cộng thêm phần AI: chấm nội dung kèm gợi ý viết lại, và kiểm tra website có được Gemini/Google AI trích dẫn không.</p>
        </div>
        @if (auth()->user()->isAdmin())
            <a href="{{ route('seocheck.admin.config') }}" class="btn"><i class="ti ti-adjustments"></i>Cấu hình AI</a>
        @endif
    </div>

    @unless ($aiReady)
        <p class="mt-4 rounded-md bg-warning-soft px-3 py-2.5 text-[13px]"><i class="ti ti-alert-triangle text-warning"></i> Chưa có API key Gemini nên phần AI chưa chạy được. {{ auth()->user()->isAdmin() ? 'Nhập key ở Cấu hình AI.' : 'Nhờ quản trị viên nhập key.' }}</p>
    @endunless

    <form method="POST" action="{{ route('seocheck.staff.store') }}" class="card mt-5 p-5" x-data="busyForm" @submit="submit($event)">
        @csrf
        @include('partials.flash')
        <label for="url" class="label">Link cần kiểm tra</label>
        <div class="flex flex-col gap-2 sm:flex-row">
            <input id="url" name="url" class="input h-10" required value="{{ old('url') }}" placeholder="tenmien.vn hoặc link bài viết">
            <select name="mode" class="select h-10 sm:w-56" aria-label="Chế độ kiểm tra">
                <option value="auto">Tự nhận diện</option>
                @foreach (\App\Modules\SeoCheck\Support\PageTypeDetector::MODES as $mode => $label)
                    <option value="{{ $mode }}" @selected(old('mode') === $mode)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="btn btn-primary h-10 justify-center"><i class="ti ti-search"></i>Kiểm tra</button>
        </div>
        <label class="mt-3 inline-flex items-center gap-2 text-[13px] text-ink-2"><input type="checkbox" name="fresh" value="1"> Kiểm tra mới, không dùng lại kết quả trong 24 giờ</label>
    </form>

    <section class="card mt-6 overflow-x-auto">
        <h2 class="px-5 pt-4 pb-2 font-semibold">Lượt kiểm tra gần đây</h2>
        <table class="table">
            <thead><tr><th>Link</th><th>Chế độ</th><th>Điểm</th><th>AI</th><th>Lúc</th></tr></thead>
            <tbody>
                @forelse ($recent as $c)
                    <tr>
                        <td class="max-w-[360px] truncate"><a class="text-accent hover:underline" href="{{ route('seocheck.staff.show', $c) }}">{{ $c->url }}</a></td>
                        <td>{{ \App\Modules\SeoCheck\Support\PageTypeDetector::MODES[$c->mode] ?? $c->mode }}</td>
                        <td>{{ $c->isDone() ? ($c->score ?? '–') : 'đang chạy' }}</td>
                        <td>{{ ! empty($c->results['ai']) ? 'Có' : '' }}</td>
                        <td class="whitespace-nowrap text-ink-3">{{ $c->created_at->timezone(config('app.timezone'))->format('H:i d/m') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-ink-3">Chưa có lượt kiểm tra nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </section>
</div>
@endsection
