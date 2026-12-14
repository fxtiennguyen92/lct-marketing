@extends('seocheck::layout')

@section('content')
    <style>
        /* Một chuyển động duy nhất: các nhận xét bên cạnh robots.txt hiện lần lượt khi tải trang */
        .verdict { animation: verdict-in .5s var(--ease-out) both; }
        .verdict:nth-of-type(2) { animation-delay: .35s; }
        .verdict:nth-of-type(3) { animation-delay: .7s; }
        @keyframes verdict-in { from { opacity: 0; transform: translateX(-6px); } }
        @media (prefers-reduced-motion: reduce) { .verdict { animation: none; } }
    </style>

    <section class="grid items-center gap-10 lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)] lg:gap-14 lg:py-8">
        <div>
            <h1 class="text-[34px] leading-[40px] sm:text-[46px] sm:leading-[52px] font-semibold tracking-[-0.025em] text-balance">
                ChatGPT có đọc được website của bạn không?
            </h1>
            <p class="mt-4 max-w-[46ch] text-[16px] leading-7 text-ink-2">
                Kiểm tra trong một phút những lỗi khiến Google, ChatGPT, Claude và Perplexity bỏ qua website. Miễn phí, không cần đăng ký.
            </p>

            <form method="POST" action="{{ route('seocheck.public.store') }}" class="mt-7 max-w-[520px]" x-data="busyForm" @submit="submit($event)">
                @csrf
                <label for="url" class="sr-only">Địa chỉ website</label>
                {{-- Điện thoại: ô nhập và nút tách thành hai khối cao 52px. Từ sm: gộp thành một thanh, nút nằm bên phải --}}
                <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:gap-2 sm:rounded-xl sm:border sm:border-line-strong sm:bg-surface sm:p-1.5 sm:shadow-[var(--lift-1)] sm:focus-within:border-accent sm:focus-within:shadow-[var(--focus)]">
                    <div class="flex h-[52px] items-center gap-2.5 rounded-xl border border-line-strong bg-surface px-3.5 shadow-[var(--lift-1)] focus-within:border-accent focus-within:shadow-[var(--focus)] sm:h-11 sm:flex-1 sm:border-0 sm:bg-transparent sm:px-1 sm:pl-2.5 sm:shadow-none sm:focus-within:shadow-none">
                        <i class="ti ti-world shrink-0 text-[20px] text-ink-3 sm:text-[18px]" aria-hidden="true"></i>
                        <input id="url" name="url" type="text" inputmode="url" autocomplete="url" autocapitalize="off" autocorrect="off" spellcheck="false" enterkeyhint="go" required
                               value="{{ old('url') }}" placeholder="tenmien.vn"
                               class="h-full min-w-0 flex-1 bg-transparent text-[16px] outline-none shadow-none focus-visible:shadow-none placeholder:text-ink-3"
                               aria-describedby="url-help @error('url') url-error @enderror">
                    </div>
                    <button type="submit" class="btn btn-primary h-[52px] w-full justify-center rounded-xl px-5 text-[15px] sm:h-11 sm:w-auto sm:rounded-lg sm:text-[14px]">
                        <i class="ti ti-search sm:hidden"></i>Kiểm tra website
                    </button>
                </div>
                @error('url')
                    <p id="url-error" class="mt-2 text-sm text-danger">{{ $message }}</p>
                @enderror
                <p id="url-help" class="mt-2.5 text-[13px] text-ink-3">Nhập tên miền để kiểm tra cả website, hoặc dán link một bài blog để kiểm tra riêng bài đó.</p>
            </form>
        </div>

        {{-- Hình minh hoạ: một robots.txt thật, kèm nhận xét bot nào đọc được --}}
        <figure aria-label="Ví dụ robots.txt đang chặn ChatGPT">
            <div class="overflow-hidden rounded-xl border border-line bg-surface shadow-[var(--lift-2)]">
                <div class="flex items-center gap-2 border-b border-line bg-surface-2 px-4 py-2.5 text-[13px] text-ink-2">
                    <i class="ti ti-file-text text-[16px] text-ink-3"></i> shopcuaban.vn/robots.txt
                </div>
                <div class="space-y-4 p-4 sm:p-5">
                    <div class="verdict grid gap-2 sm:grid-cols-[1fr_auto] sm:items-center">
                        <pre class="font-mono text-[13px] leading-6 text-ink"><span class="text-ink-3">User-agent:</span> Googlebot
<span class="text-ink-3">Allow:</span> /</pre>
                        <span class="badge badge-success justify-self-start h-auto py-1 text-[12px]"><i class="ti ti-circle-check"></i> Google đọc được</span>
                    </div>
                    <div class="verdict grid gap-2 rounded-lg bg-danger-soft p-3 -mx-1 sm:grid-cols-[1fr_auto] sm:items-center">
                        <pre class="font-mono text-[13px] leading-6 text-ink"><span class="text-ink-3">User-agent:</span> OAI-SearchBot
<span class="text-ink-3">Disallow:</span> /</pre>
                        <span class="badge badge-danger justify-self-start h-auto py-1 text-[12px]"><i class="ti ti-circle-x"></i> ChatGPT bị chặn</span>
                    </div>
                    <div class="verdict grid gap-2 sm:grid-cols-[1fr_auto] sm:items-center">
                        <pre class="font-mono text-[13px] leading-6 text-ink"><span class="text-ink-3">User-agent:</span> GPTBot
<span class="text-ink-3">Disallow:</span> /</pre>
                        <span class="badge justify-self-start whitespace-normal h-auto py-1 text-[12px]"><i class="ti ti-info-circle"></i> Chỉ chặn huấn luyện AI</span>
                    </div>
                </div>
            </div>
            <figcaption class="mt-3 text-[13px] leading-5 text-ink-3">
                Hai dòng này đủ để ChatGPT không bao giờ trích dẫn website. Lỗi kiểu này rất khó tự phát hiện.
            </figcaption>
        </figure>
    </section>

    <section class="mt-16 border-t border-line pt-8 sm:mt-20">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="text-[15px] font-semibold">Những gì được kiểm tra</h2>
            <a href="{{ route('seocheck.public.criteria') }}" class="text-[13px] font-medium text-accent hover:underline">Xem tiêu chuẩn và tác dụng từng tiêu chí</a>
        </div>
        <ul class="mt-4 grid gap-x-8 gap-y-3 text-ink-2 sm:grid-cols-2 lg:grid-cols-3">
            <li class="flex gap-2.5"><i class="ti ti-robot mt-0.5 text-[18px] text-accent"></i>Bot của Google, ChatGPT, Claude, Perplexity có bị chặn không</li>
            <li class="flex gap-2.5"><i class="ti ti-shield mt-0.5 text-[18px] text-accent"></i>Tường lửa, Cloudflare có chặn nhầm bot AI không</li>
            <li class="flex gap-2.5"><i class="ti ti-code mt-0.5 text-[18px] text-accent"></i>Nội dung có hiện khi không chạy JavaScript không</li>
            <li class="flex gap-2.5"><i class="ti ti-sitemap mt-0.5 text-[18px] text-accent"></i>Sitemap, HTTPS và thẻ chặn lập chỉ mục</li>
            <li class="flex gap-2.5"><i class="ti ti-building-store mt-0.5 text-[18px] text-accent"></i>Thông tin thương hiệu: schema, trang Giới thiệu, Liên hệ</li>
            <li class="flex gap-2.5"><i class="ti ti-article mt-0.5 text-[18px] text-accent"></i>Bài blog: tiêu đề dạng câu hỏi, tác giả, ngày cập nhật, độ dài</li>
        </ul>
    </section>
@endsection
