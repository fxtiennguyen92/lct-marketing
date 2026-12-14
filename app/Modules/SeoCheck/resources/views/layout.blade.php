<!DOCTYPE html>
<html lang="vi" data-palette="{{ \App\Models\User::DEFAULT_PALETTE }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">
    <title>{{ $title ?? 'Check SEO cho thời AI search' }} · LiMar</title>
    <meta name="description" content="{{ $description ?? 'Kiểm tra miễn phí website có sẵn sàng cho Google, ChatGPT, Claude, Perplexity chưa: robots.txt cho bot AI, tường lửa, sitemap, HTTPS, nội dung trong HTML, schema doanh nghiệp.' }}">
    @if ($noindex ?? false)
        <meta name="robots" content="noindex, nofollow">
    @else
        <link rel="canonical" href="{{ isset($canonical) ? preg_replace('~^https?://~', 'https://', $canonical) : 'https://'.config('seocheck.public_domain').'/' }}">
    @endif
    <meta property="og:type" content="website">
    <meta property="og:locale" content="vi_VN">
    <meta property="og:title" content="{{ $title ?? 'Check SEO cho thời AI search' }}">
    <meta property="og:description" content="{{ $description ?? 'Website của bạn có được ChatGPT, Gemini, Claude đọc và trích dẫn không? Kiểm tra miễn phí trong một phút.' }}">
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <script>
        (function () {
            var t = null;
            try { t = localStorage.getItem('limar-theme'); } catch (e) {}
            if (!t) t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            document.documentElement.dataset.theme = t;
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
    <header class="border-b border-line bg-surface">
        <div class="mx-auto max-w-5xl px-5 h-14 flex items-center justify-between">
            <a href="{{ route('seocheck.public.home') }}" class="inline-flex items-center gap-2 font-semibold tracking-tight">
                <span class="inline-grid place-items-center size-[22px] rounded-md bg-ink text-accent"><i class="ti ti-radar-2 text-[15px]"></i></span>
                <span>Check SEO <span class="text-ink-2 font-medium">· LiMar</span></span>
            </a>
            <div class="flex items-center gap-1">
                <a href="{{ route('seocheck.public.criteria') }}" class="btn btn-ghost" @if (request()->routeIs('seocheck.public.criteria')) aria-current="page" @endif>Tiêu chí kiểm tra</a>
                <x-theme-toggle />
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-5xl px-5 py-10">
        @yield('content')
    </main>

    <footer class="mx-auto max-w-5xl px-5 pb-10 text-xs text-ink-3">
        © {{ date('Y') }} Licortech. Công cụ kiểm tra miễn phí, kết quả mang tính tham khảo.
    </footer>
</body>
</html>
