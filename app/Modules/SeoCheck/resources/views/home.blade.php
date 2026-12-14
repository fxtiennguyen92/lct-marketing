@extends('seocheck::layout')

@section('content')
    <section class="max-w-2xl">
        <h1 class="text-[28px] leading-[36px] font-semibold tracking-tight">Website của bạn có được AI đọc và trích dẫn không?</h1>
        <p class="mt-3 text-ink-2 text-[15px] leading-6">
            Nhập địa chỉ website để kiểm tra những lỗi kỹ thuật khiến Google, ChatGPT, Claude và Perplexity
            không đọc được hoặc bỏ qua website của bạn. Miễn phí, không cần đăng ký.
        </p>

        <form method="POST" action="{{ route('seocheck.public.store') }}" class="mt-6" x-data="busyForm" @submit="submit($event)">
            @csrf
            <label for="url" class="label">Địa chỉ website</label>
            <div class="flex flex-col sm:flex-row gap-2">
                <input id="url" name="url" type="text" inputmode="url" autocomplete="url" required
                       value="{{ old('url') }}" placeholder="tenmien.vn" class="input h-11 text-[15px]"
                       aria-describedby="url-help @error('url') url-error @enderror">
                <button type="submit" class="btn btn-primary h-11 px-5 justify-center">
                    <i class="ti ti-search"></i> Kiểm tra
                </button>
            </div>
            @error('url')
                <p id="url-error" class="mt-2 text-sm text-danger">{{ $message }}</p>
            @enderror
            <p id="url-help" class="help">Công cụ kiểm tra theo tên miền (trang chủ, robots.txt, sitemap). Mất khoảng 20–60 giây.</p>
        </form>
    </section>

    <section class="mt-12 max-w-2xl">
        <h2 class="text-base font-semibold">Công cụ kiểm tra những gì</h2>
        <dl class="mt-4 divide-y divide-line border-y border-line">
            <div class="py-3 sm:grid sm:grid-cols-[200px_1fr] sm:gap-4">
                <dt class="font-medium">robots.txt và bot AI</dt>
                <dd class="text-ink-2">Website có đang vô tình chặn bot tìm kiếm của ChatGPT (OAI-SearchBot), Claude, Perplexity, Google, Bing không. Phân biệt với bot chỉ lấy dữ liệu huấn luyện.</dd>
            </div>
            <div class="py-3 sm:grid sm:grid-cols-[200px_1fr] sm:gap-4">
                <dt class="font-medium">Tường lửa</dt>
                <dd class="text-ink-2">Thử truy cập bằng chính danh tính của các bot AI để phát hiện Cloudflare, plugin bảo mật đang chặn chúng.</dd>
            </div>
            <div class="py-3 sm:grid sm:grid-cols-[200px_1fr] sm:gap-4">
                <dt class="font-medium">Nội dung trong HTML</dt>
                <dd class="text-ink-2">Nhiều bot AI không chạy JavaScript. Nếu nội dung chỉ hiện sau khi chạy JS, bot sẽ thấy một trang trắng.</dd>
            </div>
            <div class="py-3 sm:grid sm:grid-cols-[200px_1fr] sm:gap-4">
                <dt class="font-medium">Sitemap, HTTPS, noindex</dt>
                <dd class="text-ink-2">Các điều kiện cơ bản để được lập chỉ mục, kèm hướng dẫn IndexNow cho Bing và ChatGPT.</dd>
            </div>
            <div class="py-3 sm:grid sm:grid-cols-[200px_1fr] sm:gap-4">
                <dt class="font-medium">Nhận diện thương hiệu</dt>
                <dd class="text-ink-2">Schema Organization/LocalBusiness, trang Giới thiệu, Liên hệ, Chính sách: những tín hiệu giúp Google và AI tin website.</dd>
            </div>
        </dl>
        <p class="mt-4 text-xs text-ink-3">Mỗi lỗi đều kèm hướng dẫn sửa bằng tiếng Việt. Kết quả của cùng một website được giữ 24 giờ.</p>
    </section>
@endsection
