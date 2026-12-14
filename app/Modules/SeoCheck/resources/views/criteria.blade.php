@extends('seocheck::layout', [
    'title' => 'Tiêu chí kiểm tra SEO cho AI search',
    'description' => 'Công cụ Check SEO kiểm tra những gì, tiêu chuẩn đạt từng tiêu chí và vì sao tiêu chí đó quan trọng với Google, ChatGPT, Claude, Perplexity.',
    'canonical' => route('seocheck.public.criteria'),
])

@php
    $weights = config('seocheck.weights');
    $importance = function (string $id, string $standard) use ($weights) {
        if (str_starts_with($standard, 'Chỉ để thông tin') || str_starts_with($standard, 'Kết quả')) {
            return ['Không tính điểm', 'badge'];
        }
        $w = $weights[$id] ?? 1;

        return match (true) {
            $w >= 5 => ['Rất quan trọng', 'badge badge-danger'],
            $w >= 3 => ['Quan trọng', 'badge badge-warning'],
            default => ['Nên có', 'badge badge-accent'],
        };
    };
@endphp

@section('content')
    <section class="max-w-3xl">
        <h1 class="text-[30px] leading-[38px] sm:text-[38px] sm:leading-[46px] font-semibold tracking-[-0.02em] text-balance">Công cụ kiểm tra những gì, và vì sao</h1>
        <p class="mt-4 text-[16px] leading-7 text-ink-2">
            Khách hàng ngày càng hỏi thẳng Google AI, ChatGPT, Claude, Perplexity thay vì tự bấm từng link. Các AI này chỉ trả lời bằng những trang chúng đọc được và tin được.
            Check SEO tìm những lỗi khiến website bị bỏ qua: bot bị chặn, nội dung bot không đọc được, thiếu thông tin để Google tin doanh nghiệp, bài viết khó trích dẫn.
            Mỗi lỗi đều kèm cách sửa cụ thể.
        </p>
    </section>

    <section class="mt-8 max-w-3xl rounded-xl border border-line bg-surface p-5">
        <h2 class="font-semibold">Cách tính điểm</h2>
        <p class="mt-2 text-ink-2">
            Điểm sẵn sàng cho AI search từ 0 đến 100, là trung bình có trọng số của các tiêu chí: <span class="text-success font-medium">đạt</span> được trọn điểm,
            <span class="text-warning font-medium">nên sửa</span> được một nửa, <span class="text-danger font-medium">lỗi</span> không được điểm.
            Tiêu chí ghi "Rất quan trọng" nặng gấp 5 lần tiêu chí "Nên có". Mục thông tin không tính điểm.
        </p>
        <p class="mt-2 text-ink-2">Từ 80 điểm: website đã sẵn sàng. 50–79: còn vài lỗi đáng sửa. Dưới 50: có lỗi khiến AI khó đọc hoặc bỏ qua website.</p>
    </section>

    <nav class="mt-8 flex flex-wrap gap-2" aria-label="Nhóm tiêu chí">
        @foreach ($groups as $key => $group)
            <a href="#{{ $key }}" class="btn">{{ $group['title'] }}</a>
        @endforeach
    </nav>

    @foreach ($groups as $key => $group)
        <section id="{{ $key }}" class="mt-12 scroll-mt-6">
            <h2 class="text-[22px] leading-[30px] font-semibold tracking-tight">{{ $group['title'] }}</h2>
            <p class="mt-2 max-w-3xl text-ink-2">{{ $group['intro'] }}</p>

            <div class="mt-5 divide-y divide-line border-y border-line">
                @foreach ($group['items'] as $item)
                    @php([$label, $badge] = $importance($item['id'], $item['standard']))
                    <article class="py-5 lg:grid lg:grid-cols-[260px_1fr] lg:gap-8">
                        <div>
                            <h3 class="font-semibold">{{ $item['title'] }}</h3>
                            <span class="{{ $badge }} mt-1.5">{{ $label }}</span>
                        </div>
                        <dl class="mt-3 space-y-2.5 lg:mt-0 text-[14px] leading-6">
                            <div class="sm:grid sm:grid-cols-[110px_1fr] sm:gap-3">
                                <dt class="text-ink-3">Kiểm tra gì</dt>
                                <dd class="text-ink-2">{{ $item['what'] }}</dd>
                            </div>
                            <div class="sm:grid sm:grid-cols-[110px_1fr] sm:gap-3">
                                <dt class="text-ink-3">Tiêu chuẩn</dt>
                                <dd class="text-ink">{{ $item['standard'] }}</dd>
                            </div>
                            <div class="sm:grid sm:grid-cols-[110px_1fr] sm:gap-3">
                                <dt class="text-ink-3">Tác dụng</dt>
                                <dd class="text-ink-2">{{ $item['why'] }}</dd>
                            </div>
                        </dl>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach

    <section class="mt-12 max-w-3xl rounded-xl border border-line bg-surface p-5">
        <h2 class="font-semibold">Giới hạn của công cụ</h2>
        <ul class="mt-2 list-disc space-y-1.5 pl-5 text-ink-2">
            <li>Đạt hết các tiêu chí không bảo đảm được AI trích dẫn. Công cụ chỉ kiểm tra website có đủ điều kiện để được đọc và tin hay không; việc được chọn còn phụ thuộc chất lượng nội dung và mức độ thương hiệu được nhắc tới ở nơi khác (báo chí, diễn đàn, trang review).</li>
            <li>Kiểm tra tường lửa đo từ máy chủ của công cụ, không phải từ IP thật của các bot, nên chỉ mang tính tham khảo.</li>
            <li>Công cụ đọc HTML gốc như bot không chạy JavaScript, nên có thể khác với những gì bạn thấy trên trình duyệt. Đó cũng chính là điều cần kiểm tra.</li>
            <li>Kết quả của cùng một link được giữ 24 giờ.</li>
        </ul>
    </section>

    <div class="mt-10">
        <a href="{{ route('seocheck.public.home') }}" class="btn btn-primary h-11 px-5 text-[14px]"><i class="ti ti-search"></i>Kiểm tra website của bạn</a>
    </div>
@endsection
