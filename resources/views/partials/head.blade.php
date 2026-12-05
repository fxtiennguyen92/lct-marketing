<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="color-scheme" content="light dark">
<title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
{{-- Thông tin xem trước khi chia sẻ link (WhatsApp, Facebook, Zalo, Messenger, LinkedIn, X) --}}
@php($shareDescription = 'Dashboard tổng hợp số liệu marketing: website, tìm kiếm Google và mạng xã hội của từng khách hàng, cập nhật mỗi ngày.')
<meta name="description" content="{{ $shareDescription }}">
<meta name="theme-color" content="#070b18">
<meta property="og:type" content="website">
<meta property="og:site_name" content="{{ config('app.name') }}">
<meta property="og:locale" content="vi_VN">
<meta property="og:url" content="{{ url('/') }}">
<meta property="og:title" content="{{ config('app.name') }} · Kết quả marketing trên một màn hình">
<meta property="og:description" content="{{ $shareDescription }}">
<meta property="og:image" content="{{ asset('og-image.jpg') }}">
<meta property="og:image:type" content="image/jpeg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="LicorMarketing: dashboard số liệu marketing với biểu đồ cột, biểu đồ đường và biểu đồ tròn">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ config('app.name') }} · Kết quả marketing trên một màn hình">
<meta name="twitter:description" content="{{ $shareDescription }}">
<meta name="twitter:image" content="{{ asset('og-image.jpg') }}">
{{-- Đặt theme và bảng màu trước khi vẽ trang để không bị nháy màu --}}
<script>
    (function () {
        var t = null;
        try { t = localStorage.getItem('limar-theme'); } catch (e) {}
        if (!t) t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        document.documentElement.dataset.theme = t;
        // Quản trị/quản lý: bảng màu lưu trên trình duyệt (khách hàng lưu theo tài khoản trên server)
        var root = document.documentElement;
        if (root.hasAttribute('data-palette-local')) {
            var p = null;
            try { p = localStorage.getItem('limar-palette'); } catch (e) {}
            if (p && @js(\App\Models\User::PALETTES).indexOf(p) !== -1) root.dataset.palette = p;
        }
    })();
</script>
@vite(['resources/css/app.css', 'resources/js/app.js'])
