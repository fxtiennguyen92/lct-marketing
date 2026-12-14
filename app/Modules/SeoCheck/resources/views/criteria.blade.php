@extends('seocheck::layout', [
    'title' => 'Tiêu chí kiểm tra SEO cho AI search',
    'description' => 'Công cụ Check SEO kiểm tra những gì, tiêu chuẩn đạt từng tiêu chí và vì sao tiêu chí đó quan trọng với Google, ChatGPT, Claude, Perplexity.',
    'canonical' => route('seocheck.public.criteria'),
])

@php
    $weights = config('seocheck.weights');
    $importance = function (string $id) use ($weights) {
        $w = $weights[$id] ?? 0;

        return match (true) {
            $w <= 0 => ['Không tính điểm', 'badge'],
            $w >= 4 => ["Rất quan trọng · trọng số {$w}", 'badge badge-danger'],
            $w >= 2 => ["Quan trọng · trọng số {$w}", 'badge badge-warning'],
            default => ["Nên có · trọng số {$w}", 'badge'],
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
            <span class="font-medium text-ink">Điểm sẵn sàng kỹ thuật</span> từ 0 đến 100 là trung bình có trọng số của các tiêu chí: <span class="text-success font-medium">đạt</span> được trọn trọng số,
            <span class="text-warning font-medium">nên sửa</span> được một nửa, <span class="text-danger font-medium">lỗi</span> không được gì. Trọng số của từng tiêu chí ghi ngay cạnh tên tiêu chí bên dưới; mục "Không tính điểm" chỉ để thông tin.
        </p>
        <p class="mt-2 text-ink-2">
            Điểm này chỉ đo điều kiện kỹ thuật để được đọc và được tin, <span class="font-medium text-ink">không đo chất lượng nội dung</span>. Theo Google, nội dung độc đáo, có góc nhìn riêng mới là yếu tố quan trọng nhất; phần đó được chấm riêng bằng AI.
        </p>
        <p class="mt-2 text-ink-2">
            <span class="font-medium text-ink">Lỗi bị loại:</span> khi website bị loại khỏi Google hoặc Bing (trang không tải được, noindex, nosnippet, robots.txt chặn Googlebot/Bingbot hoặc robots.txt lỗi máy chủ/429), điểm bị giới hạn tối đa {{ config('seocheck.thresholds.knockout_cap') }}, dù các tiêu chí khác đạt.
            Kết quả còn có bảng kết luận cho từng công cụ (Google, Bing, ChatGPT, Claude, Perplexity): đủ điều kiện, có nguy cơ, hay bị loại.
        </p>
        <p class="mt-2 text-ink-2">
            Google không công bố một bộ tiêu chuẩn có con số để chấm điểm website, nên mỗi tiêu chí đều ghi rõ nguồn.
            Chỉ tiêu chí <span class="font-medium text-ink">theo tài liệu chính thức</span> mới có trọng số cao và có thể bị đánh "lỗi".
            Tiêu chí theo <span class="font-medium text-ink">quy ước của ngành</span> hoặc <span class="font-medium text-ink">từ nghiên cứu AI search</span> có trọng số thấp và nặng nhất là "nên sửa".
            Các con số là lựa chọn của công cụ, có thể thay đổi khi có tài liệu hoặc nghiên cứu mới.
        </p>
        <p class="mt-2 text-ink-2">Từ 80 điểm: điều kiện kỹ thuật đã tốt. 50–79: còn vài lỗi đáng sửa. Dưới 50: có lỗi khiến Google hoặc AI khó đọc hoặc bỏ qua website.</p>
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
                    @php([$label, $badge] = $importance($item['id']))
                    <article class="py-5 lg:grid lg:grid-cols-[260px_1fr] lg:gap-8">
                        <div>
                            <h3 class="font-semibold">{{ $item['title'] }}</h3>
                            <div class="mt-1.5 flex flex-wrap gap-1.5">
                                <span class="{{ $badge }}">{{ $label }}</span>
                                @php([$sourceLabel, $sourceBadge] = \App\Modules\SeoCheck\Support\Criteria::SOURCES[$item['source']])
                                <span class="{{ $sourceBadge }}">{{ $sourceLabel }}</span>
                            </div>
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
                            @if (! empty($item['links']))
                                <div class="sm:grid sm:grid-cols-[110px_1fr] sm:gap-3">
                                    <dt class="text-ink-3">Nguồn</dt>
                                    <dd class="flex flex-wrap gap-x-4 gap-y-1">
                                        @foreach ($item['links'] as [$linkLabel, $href])
                                            <a href="{{ $href }}" target="_blank" rel="noopener" class="text-accent hover:underline">{{ $linkLabel }}</a>
                                        @endforeach
                                    </dd>
                                </div>
                            @endif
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
            <li>Chưa kiểm tra tín hiệu ngoài website: Google Business Profile, Merchant Center, thương hiệu được nhắc ở đâu. Google khuyên doanh nghiệp địa phương và bán hàng dùng Business Profile và Merchant Center để xuất hiện trong câu trả lời AI.</li>
            <li>Chưa đo tốc độ tải trang (Core Web Vitals).</li>
            <li>Kiểm tra tường lửa đo từ máy chủ của công cụ, không phải từ IP thật của các bot, nên chỉ mang tính tham khảo.</li>
            <li>Công cụ đọc HTML gốc như bot không chạy JavaScript, nên có thể khác với những gì bạn thấy trên trình duyệt. Đó cũng chính là điều cần kiểm tra.</li>
            <li>Kết quả của cùng một link được giữ 24 giờ.</li>
        </ul>
    </section>

    <div class="mt-10">
        <a href="{{ route('seocheck.public.home') }}" class="btn btn-primary h-11 px-5 text-[14px]"><i class="ti ti-search"></i>Kiểm tra website của bạn</a>
    </div>
@endsection
