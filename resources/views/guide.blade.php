@extends('layouts.app', ['title' => 'Hướng dẫn thiết lập'])
@section('content')
@php
    $toc = [
        'tong-quan' => 'Tổng quan',
        'cong-ty' => '1. Tạo công ty và người dùng',
        'ga4' => '2. Google Analytics 4',
        'gsc' => '3. Search Console',
        'google-ads' => '3b. Google Ads',
        'facebook' => '4. Facebook Page',
        'token-rieng' => '4c. Khi khách không duyệt được',
        'instagram' => '5. Instagram',
        'chon-nguon' => '6. Chọn nguồn trên dashboard',
        'kiem-tra' => '7. Kiểm tra và xử lý lỗi',
    ];
@endphp
<div class="lg:grid lg:grid-cols-[220px_minmax(0,1fr)] gap-10 max-w-6xl">
    <nav class="hidden lg:block" aria-label="Mục lục">
        <div class="sticky top-20 space-y-0.5">
            <p class="text-[11px] text-ink-3 mb-2">Mục lục</p>
            @foreach ($toc as $id => $label)
                <a href="#{{ $id }}" class="block text-[13px] text-ink-2 hover:text-ink py-1">{{ $label }}</a>
            @endforeach
        </div>
    </nav>

    <article class="min-w-0 max-w-3xl guide">
        <h1 class="text-2xl font-semibold tracking-tight">Hướng dẫn thiết lập khách hàng mới</h1>
        <p class="text-ink-2 mt-2">Làm theo thứ tự dưới đây cho mỗi khách hàng. Khách hàng không cần làm gì trên dashboard, chỉ cần cấp quyền cho bạn ở Google và Facebook, sau đó đăng nhập để xem. Tên các mục trên trang của Google và Meta ghi theo giao diện tiếng Việt, kèm tên tiếng Anh trong ngoặc; tên tiếng Việt có thể khác đôi chút tuỳ lúc Google/Meta cập nhật giao diện.</p>

        @unless ($serviceAccountEmail && $hasSystemToken)
            <div class="mt-5 flex gap-3 rounded-md bg-warning-soft p-4 text-[13px]">
                <i class="ti ti-alert-triangle text-warning text-lg shrink-0"></i>
                <div>
                    <p class="font-medium">Chưa cấu hình kết nối chung</p>
                    <p class="text-ink-2 mt-0.5">
                        {{ $serviceAccountEmail ? '' : 'Thiếu Service Account Google. ' }}{{ $hasSystemToken ? '' : 'Thiếu System User token Meta. ' }}
                        Quản trị viên cấu hình một lần ở
                        @if (auth()->user()->isAdmin())<a href="{{ route('admin.settings') }}" class="text-accent underline underline-offset-2">Cài đặt → Kết nối GSA, Meta</a>@else Cài đặt → Kết nối GSA, Meta (tài khoản quản trị)@endif.
                    </p>
                </div>
            </div>
        @endunless

        {{-- Tổng quan --}}
        <section id="tong-quan" class="scroll-mt-20">
            <h2>Tổng quan</h2>
            <div class="grid sm:grid-cols-3 gap-3 mt-3">
                @foreach ([
                    ['ti-building', 'Tạo công ty', 'Trên dashboard, tạo công ty và gán tài khoản khách hàng.'],
                    ['ti-user-plus', 'Cấp quyền', 'Thêm email Service Account vào GA4, Search Console; gán Page cho System User.'],
                    ['ti-plug-connected', 'Chọn nguồn', 'Chọn property, site và Page. Hệ thống tự lấy dữ liệu 90 ngày.'],
                ] as $i => [$icon, $title, $text])
                    <div class="card p-4">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full bg-accent-soft text-accent text-xs font-semibold flex items-center justify-center">{{ $i + 1 }}</span>
                            <i class="ti {{ $icon }} text-ink-2"></i>
                        </div>
                        <p class="font-medium mt-2">{{ $title }}</p>
                        <p class="text-[13px] text-ink-2 mt-1">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        @if ($serviceAccountEmail)
            <div class="mt-6 card p-4" x-data="{ copied: false }">
                <p class="text-[13px] text-ink-2 mb-2">Email Service Account dùng ở bước 2, 3 và 3b:</p>
                <div class="flex gap-2">
                    <input class="input font-mono text-[13px]" value="{{ $serviceAccountEmail }}" readonly @focus="$el.select()">
                    <button type="button" class="btn shrink-0" @click="navigator.clipboard.writeText(@js($serviceAccountEmail)); copied = true; setTimeout(() => copied = false, 1500)">
                        <i class="ti" :class="copied ? 'ti-check' : 'ti-copy'"></i><span x-text="copied ? 'Đã chép' : 'Chép'"></span>
                    </button>
                </div>
            </div>
        @endif

        {{-- 1 --}}
        <section id="cong-ty" class="scroll-mt-20">
            <h2>1. Tạo công ty và người dùng</h2>
            <ol>
                <li>Vào <a href="{{ route('admin.companies.create') }}">Công ty → Thêm công ty</a>. Nhập tên, website.</li>
                <li>Ở ô <b>Từ khóa thương hiệu</b>, nhập tên thương hiệu và các cách viết khác, phân cách bằng dấu phẩy (ví dụ: <code>licortech, lct, licor tech</code>). Dùng để tách lượt nhấp từ truy vấn thương hiệu trong Search Console.</li>
                <li>Nếu khách hàng chưa có tài khoản: vào <a href="{{ route('admin.users.create') }}">Người dùng → Thêm người dùng</a>, chọn vai trò <b>Người dùng</b>, tích công ty của họ. Một người có thể xem nhiều công ty.</li>
                <li>Gửi email và mật khẩu cho khách. Khách nên đổi mật khẩu ở menu tài khoản sau lần đăng nhập đầu.</li>
            </ol>
        </section>

        {{-- 2 --}}
        <section id="ga4" class="scroll-mt-20">
            <h2>2. Google Analytics 4</h2>
            <p>Tên các mục ghi theo giao diện tiếng Việt, kèm tên tiếng Anh trong ngoặc. Cần một tài khoản có vai trò <b>Quản trị viên (Administrator)</b> trên tài sản GA4 của khách (bạn hoặc khách tự làm).</p>
            <ol>
                <li>Mở <a href="https://analytics.google.com" target="_blank" rel="noopener">analytics.google.com</a>, chọn đúng tài sản (property) của khách ở góc trên bên trái.</li>
                <li>Bấm <b>Quản trị (Admin)</b>, biểu tượng bánh răng ở góc dưới bên trái.</li>
                <li>Trong phần <b>Tài sản (Property)</b>, chọn <b>Quản lý quyền truy cập (Property access management)</b>.</li>
                <li>Bấm nút <b>+</b> ở góc trên bên phải → <b>Thêm người dùng (Add users)</b>.</li>
                <li>Dán email Service Account. <b>Bỏ tích</b> "Thông báo cho người dùng mới qua email (Notify new users by email)" vì email này không nhận thư.</li>
                <li>Chọn vai trò <b>Người xem (Viewer)</b> → <b>Thêm (Add)</b>.</li>
            </ol>
            <p class="note">Nếu khách có nhiều tài sản (nhiều website), lặp lại cho từng tài sản. Có thể cấp ở phần <b>Tài khoản (Account)</b> → <b>Quản lý quyền truy cập (Account access management)</b> để tự áp dụng cho mọi tài sản trong tài khoản đó.</p>
        </section>

        {{-- 3 --}}
        <section id="gsc" class="scroll-mt-20">
            <h2>3. Google Search Console</h2>
            <p>Cần tài khoản là <b>Chủ sở hữu (Owner)</b> của trang web trong Search Console.</p>
            <ol>
                <li>Mở <a href="https://search.google.com/search-console" target="_blank" rel="noopener">search.google.com/search-console</a>, chọn trang web của khách.</li>
                <li>Menu trái → <b>Cài đặt (Settings)</b> → <b>Người dùng và quyền (Users and permissions)</b>.</li>
                <li>Bấm <b>Thêm người dùng (Add user)</b>, dán email Service Account.</li>
                <li>Chọn quyền <b>Người dùng bị hạn chế (Restricted)</b> → <b>Thêm (Add)</b>.</li>
            </ol>
            <p class="note">Nên dùng tài sản dạng <b>Miền (Domain)</b> (<code>sc-domain:tenmien.vn</code>) vì gồm cả http/https và mọi tên miền phụ. Nếu khách chỉ có tài sản dạng <b>Tiền tố URL (URL prefix)</b>, vẫn dùng được bình thường.</p>
        </section>

        <section id="google-ads" class="scroll-mt-20">
            <h2>3b. Google Ads</h2>
            <p>Có hai cách. <b>Cách 1 (qua GA4)</b> không cần xin quyền gì thêm. <b>Cách 2 (Google Ads API)</b> cho số liệu khớp hẳn với Google Ads nhưng phải được Google duyệt.</p>
            <h3>Cách 1: liên kết Google Ads với GA4 của khách</h3>
            <ol>
                <li>Trong GA4 của khách: <b>Quản trị (Admin)</b> → <b>Đường liên kết sản phẩm (Product links)</b> → <b>Liên kết với Google Ads (Google Ads links)</b> → <b>Liên kết (Link)</b>.</li>
                <li><b>Chọn các tài khoản Google Ads (Choose Google Ads accounts)</b>, đánh dấu tài khoản của khách hoặc tài khoản quản lý (MCC) → <b>Xác nhận (Confirm)</b> → <b>Tiếp theo (Next)</b>.</li>
                <li>Giữ <b>Bật tuỳ chọn tự động gắn thẻ (Enable auto-tagging)</b> → <b>Tiếp theo (Next)</b> → <b>Gửi (Submit)</b>.</li>
                <li>Đợi tối đa 48 giờ, rồi vào <b>Nguồn dữ liệu</b> của công ty → thẻ Google Ads → chọn <b>"Qua GA4: …"</b> → <b>Lưu và kiểm tra</b>.</li>
            </ol>
            <h3>Cách 2: đọc trực tiếp qua Google Ads API</h3>
            <p>Dùng chung Service Account với GA4 và Search Console. Hai bước đầu chỉ làm <b>một lần</b> cho cả hệ thống.</p>
            <ol>
                <li>Mở <a href="https://console.cloud.google.com/apis/library/googleads.googleapis.com" target="_blank" rel="noopener">Google Ads API</a> trong đúng Cloud project chứa Service Account → <b>Bật (Enable)</b>.</li>
                <li>Ở trang tổng quan Google Ads API của project, mở <b>Nâng cấp cấp truy cập (Upgrade access level)</b> → <b>Đăng ký quyền truy cập (Apply for access)</b> để xin mức <b>Explorer</b>. Project mới chỉ có mức Test (chỉ đọc được tài khoản thử nghiệm). Không cần developer token.</li>
                <li>Mở <a href="https://ads.google.com" target="_blank" rel="noopener">ads.google.com</a>, chọn tài khoản quản lý (MCC) của bạn, hoặc tài khoản của khách.</li>
                <li><b>Quản trị (Admin)</b> → <b>Quyền truy cập và bảo mật (Access and security)</b> → nút <b>+</b>, dán email Service Account, chọn quyền <b>Chỉ đọc (Read only)</b> → <b>Thêm tài khoản (Add account)</b>.</li>
                <li>Vào <b>Nguồn dữ liệu</b> của công ty → <b>Làm mới danh sách</b> → chọn tài khoản quảng cáo.</li>
            </ol>
            <p class="note">Thêm Service Account vào MCC một lần là đọc được mọi tài khoản con. Khi kết nối thành công (cách nào cũng vậy), các biểu đồ Google Ads tự được thêm vào cuối dashboard của công ty.</p>
        </section>

        {{-- 4 --}}
        <section id="facebook" class="scroll-mt-20">
            <h2>4. Facebook Page</h2>
            <p>Page của khách cần nằm trong tài khoản doanh nghiệp (Business Manager) của bạn, do bạn sở hữu hoặc được chia sẻ quyền, sau đó gán cho người dùng hệ thống (System User).</p>
            <h3>4a. Lấy quyền truy cập Page của khách (nếu Page chưa ở trong Business Manager của bạn)</h3>
            <ol>
                <li>Vào <a href="https://business.facebook.com/settings" target="_blank" rel="noopener">business.facebook.com/settings</a> (<b>Cài đặt doanh nghiệp (Business Settings)</b>) → <b>Tài khoản (Accounts)</b> → <b>Trang (Pages)</b>.</li>
                <li>Bấm <b>Thêm (Add)</b> → <b>Yêu cầu quyền truy cập vào Trang (Request access to a Page)</b>, nhập tên hoặc URL Page của khách, chọn quyền xem nội dung và thông tin chi tiết.</li>
                <li>Khách (quản trị viên Page) duyệt yêu cầu trong Meta Business Suite hoặc thông báo của Page.</li>
            </ol>
            <h3>4b. Gán Page cho người dùng hệ thống</h3>
            <ol>
                <li><b>Cài đặt doanh nghiệp (Business Settings)</b> → <b>Người dùng (Users)</b> → <b>Người dùng hệ thống (System users)</b> → chọn System User đang dùng cho dashboard.</li>
                <li>Bấm <b>Chỉ định tài sản (Assign assets)</b> → <b>Trang (Pages)</b> → chọn Page của khách.</li>
                <li>Bật quyền xem <b>Nội dung (Content)</b> và <b>Thông tin chi tiết (Insights)</b>, không cần quyền quản lý hay đăng bài → <b>Lưu (Save)</b>.</li>
            </ol>
            <p class="note">Không cần tạo token mới: token System User hiện tại tự thấy Page vừa gán.</p>

            <h3 id="token-rieng" class="scroll-mt-20">4c. Khi khách không duyệt được yêu cầu: dùng token cá nhân</h3>
            <p>Gặp khi Page của khách thuộc một doanh nghiệp (Business) mà khách <b>chỉ là quản trị viên Page</b>, không phải quản trị viên doanh nghiệp, và không liên lạc được người giữ doanh nghiệp đó, nên yêu cầu ở bước 4a không ai duyệt.
                Cách này lấy số liệu qua tài khoản Facebook cá nhân của bạn, không cần doanh nghiệp duyệt.</p>
            <ol>
                <li><b>Khách thêm bạn vào Page.</b> Khách chuyển sang Page → <b>Cài đặt (Settings)</b> → <b>Thiết lập Trang (Page setup)</b> → <b>Quyền truy cập Trang (Page access)</b> → <b>Thêm mới (Add new)</b>, tìm tài khoản Facebook của bạn, chọn <b>quyền truy cập theo tác vụ (Task access)</b> và bật <b>Thông tin chi tiết (Insights)</b>. Không cần toàn quyền.</li>
                <li><b>Bạn chấp nhận lời mời</b> trong thông báo Facebook.</li>
                <li><b>Tạo token.</b> Mở <a href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener">Graph API Explorer</a> (công cụ cho nhà phát triển, giao diện chỉ có tiếng Anh):
                    <ul>
                        <li><b>Ứng dụng Meta (Meta App)</b>: chọn <b>LicorMarketing</b>; <b>Người dùng hoặc Trang (User or Page)</b>: chọn <b>Mã người dùng (User Token)</b>.</li>
                        <li><b>Quyền (Permissions)</b>: thêm <code>pages_show_list</code>, <code>pages_read_engagement</code>, <code>read_insights</code>, <code>instagram_basic</code>, <code>instagram_manage_insights</code>.</li>
                        <li>Bấm <b>Tạo mã truy cập (Generate Access Token)</b>. Khi Facebook hỏi chọn Page, <b>tích Page của khách</b> rồi tiếp tục. Copy token vừa tạo.</li>
                    </ul>
                </li>
                <li><b>Gia hạn token</b> (bỏ qua nếu đã nhập App ID / App Secret ở <b>Cài đặt → Kết nối GSA, Meta</b>, hệ thống tự gia hạn). Token ở bước 3 chỉ dùng được 1–2 giờ: mở <a href="https://developers.facebook.com/tools/debug/accesstoken/" target="_blank" rel="noopener">Access Token Debugger</a>, dán token → <b>Kiểm tra (Debug)</b> → <b>Gia hạn mã truy cập (Extend Access Token)</b>, copy token mới.</li>
                <li><b>Dán vào dashboard.</b> Chọn công ty của khách ở thanh trên cùng → <b>Nguồn dữ liệu</b> → phần Facebook → mở <b>Token Meta riêng cho công ty này</b> → dán token → <b>Lưu token riêng</b>. Sau đó chọn Page của khách như bình thường.</li>
            </ol>
            <p class="note">Token gốc dùng được khoảng 60 ngày, nhưng dashboard đồng bộ bằng <b>token của Page</b> lấy từ nó, loại này không hết hạn. Chỉ phải làm lại bước 3–5 khi: tài khoản của bạn bị gỡ khỏi Page, bạn đổi mật khẩu Facebook, hoặc trang Nguồn dữ liệu báo lỗi quyền.
                Khi khách lấy lại được quyền doanh nghiệp, nên chuyển về cách System User (4a–4b) và bấm <b>Bỏ token riêng</b>.</p>
        </section>

        {{-- 5 --}}
        <section id="instagram" class="scroll-mt-20">
            <h2>5. Instagram</h2>
            <p>Instagram được nhận tự động qua Facebook Page, với hai điều kiện:</p>
            <ol>
                <li>Tài khoản Instagram của khách là <b>tài khoản chuyên nghiệp (Professional account)</b>, loại Doanh nghiệp (Business) hoặc Người sáng tạo (Creator). Trên app Instagram: <b>Cài đặt (Settings)</b> → <b>Loại tài khoản và công cụ (Account type and tools)</b> → <b>Chuyển sang tài khoản chuyên nghiệp (Switch to professional account)</b>.</li>
                <li>Tài khoản đó đã <b>liên kết với Facebook Page</b> ở bước 4. Trong Meta Business Suite: <b>Cài đặt (Settings)</b> → <b>Tài sản doanh nghiệp (Business assets)</b> → <b>Tài khoản Instagram (Instagram accounts)</b> → <b>Kết nối (Connect)</b>; hoặc trên Page: <b>Cài đặt (Settings)</b> → <b>Tài khoản được liên kết (Linked accounts)</b> → <b>Instagram</b>.</li>
            </ol>
            <p class="note">Nếu liên kết sau khi đã chọn Page trên dashboard, vào Nguồn dữ liệu, bấm <b>Làm mới danh sách</b> rồi bấm <b>Lưu và kiểm tra</b> ở Facebook Page một lần nữa.</p>
        </section>

        {{-- 6 --}}
        <section id="chon-nguon" class="scroll-mt-20">
            <h2>6. Chọn nguồn trên dashboard</h2>
            <ol>
                <li>Chọn công ty của khách ở thanh trên cùng.</li>
                <li>Vào <a href="{{ route('sources.index') }}">Nguồn dữ liệu</a>. Nếu chưa thấy tài khoản vừa cấp quyền, bấm <b>Làm mới danh sách</b> (danh sách được lưu tạm 10 phút).</li>
                <li>Chọn property GA4 → <b>Lưu và kiểm tra</b>. Làm tương tự với Search Console và Facebook Page.</li>
                <li>Instagram hiện tự động nếu đủ điều kiện ở bước 5.</li>
                <li>Hệ thống lấy dữ liệu 90 ngày gần nhất ở chế độ nền (vài phút). Sau đó tự đồng bộ 6 lần mỗi ngày.</li>
                <li>Mở Dashboard để kiểm tra. Có thể thêm hoặc bớt widget qua nút <b>Widget</b>, hoặc nhấn giữ một widget để vào chế độ chỉnh sửa.</li>
            </ol>
        </section>

        {{-- 7 --}}
        <section id="kiem-tra" class="scroll-mt-20">
            <h2>7. Kiểm tra và xử lý lỗi</h2>
            <p>Bấm <b>Kiểm tra kết nối</b> ở từng nguồn trong trang Nguồn dữ liệu. Các trạng thái thường gặp:</p>
            <div class="card overflow-x-auto mt-3">
                <table class="table">
                    <thead><tr><th>Báo lỗi</th><th>Nguyên nhân</th><th>Cách xử lý</th></tr></thead>
                    <tbody>
                        <tr><td><span class="badge badge-danger">Lỗi</span> "Service Account … chưa được cấp quyền"</td><td>Chưa thêm email ở bước 2 hoặc 3, hoặc thêm nhầm property</td><td>Thêm lại email, đợi 1–2 phút rồi kiểm tra lại</td></tr>
                        <tr><td>Không thấy property/site/Page trong danh sách</td><td>Danh sách đang lưu tạm hoặc chưa cấp quyền</td><td>Bấm <b>Làm mới danh sách</b></td></tr>
                        <tr><td><span class="badge badge-warning">Cần đăng nhập lại</span></td><td>Khoá Service Account hoặc token Meta bị xoá/thu hồi</td><td>Quản trị viên cập nhật lại ở Cài đặt</td></tr>
                        <tr><td><span class="badge badge-warning">Không khả dụng</span> ở Instagram</td><td>Page chưa liên kết Instagram chuyên nghiệp</td><td>Làm bước 5, rồi lưu lại Facebook Page</td></tr>
                        <tr><td>Search Console thiếu 2–3 ngày gần nhất</td><td>Google công bố dữ liệu trễ</td><td>Bình thường, không cần xử lý</td></tr>
                        <tr><td>Đồng bộ "Một phần"</td><td>API từ chối một số chỉ số (thường do Meta đổi tên chỉ số)</td><td>Xem chi tiết ở Lịch sử đồng bộ</td></tr>
                    </tbody>
                </table>
            </div>
        </section>
    </article>
</div>

<style>
    .guide h2 { font-size: 17px; font-weight: 600; letter-spacing: -0.01em; margin: 2.25rem 0 0.75rem; }
    .guide h3 { font-size: 14px; font-weight: 600; margin: 1.25rem 0 0.5rem; }
    .guide p { line-height: 1.65; }
    .guide ol { list-style: decimal; padding-left: 1.25rem; margin-top: 0.5rem; }
    .guide ol li { padding: 0.3rem 0 0.3rem 0.25rem; line-height: 1.6; }
    .guide ol li::marker { color: var(--text-3); font-variant-numeric: tabular-nums; }
    .guide a:not(.btn) { color: var(--accent); text-decoration: underline; text-underline-offset: 2px; }
    .guide b { font-weight: 600; }
    .guide code { font-size: 12px; background: var(--surface-3); padding: 1px 5px; border-radius: 4px; }
    .guide .note { margin-top: 0.75rem; padding: 0.75rem 1rem; border-left: 2px solid var(--accent); background: var(--surface-2); font-size: 13px; color: var(--text-2); border-radius: 0; }
</style>
@endsection
