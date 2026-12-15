# LicorMarketing (LiMar)

Dashboard marketing đa khách hàng: gom số liệu **Google Analytics 4**, **Google Search Console**, **Facebook Page** và **Instagram** của từng công ty vào một màn hình, lưu lại theo ngày để xem lịch sử.

- Laravel 12 · PHP 8.3 · MySQL 8
- Blade + Alpine.js + Gridstack.js (kéo thả widget) + Apache ECharts (biểu đồ)
- Tailwind CSS 4, font Be Vietnam Pro, bảng màu mặc định "Mist blue", sáng/tối
- Toàn bộ thư viện là mã nguồn mở, miễn phí

## Tính năng

| | |
|---|---|
| Phân quyền | **Quản trị / Quản lý**: xem mọi công ty, kết nối nguồn dữ liệu, quản lý user. **Người dùng**: chỉ xem các công ty được gán; có nhiều công ty thì chọn sau khi đăng nhập. |
| Dashboard | Một dashboard tổng cho mỗi công ty, cộng một dashboard riêng cho từng kênh đã kết nối (Google Web = GA4 + Search Console, Google Ads, Facebook, Instagram) ở menu con dưới Dashboard; mỗi dashboard kênh có bố cục riêng và chỉ chứa widget của kênh đó. Menu Widget để thêm và chỉnh sửa; nhấn giữ widget để vào chế độ chỉnh sửa (kéo thả, đổi kích thước, gỡ); bố cục tự lưu. Mobile tự xếp 1 cột. Bảy bảng màu (Mist blue — mặc định, Lavender mist, Midnight và Cyan, Tropical, Sorbet, Navy heritage, Vintage earth), sáng/tối; lựa chọn bảng màu được lưu theo tài khoản với khách hàng, và lưu trên trình duyệt (localStorage) với quản trị/quản lý. |
| Khoảng thời gian | 7 ngày, 1/3/6 tháng, 1 năm hoặc tuỳ chọn; xem theo ngày, tuần, tháng; so với kỳ trước hoặc cùng kỳ năm trước. |
| Kiểm tra kết nối | Nút "Kiểm tra kết nối" gọi thử API. Widget của nguồn chưa sẵn sàng hiện lý do và nút kết nối. |
| Instagram | Tự phát hiện tài khoản Instagram Business/Creator liên kết với Page. Không có → widget báo "không khả dụng". |
| Ghi chú sự kiện | Đánh dấu mốc (ra mắt web, chạy campaign…) hiện trên mọi biểu đồ theo ngày. |

### Widget có sẵn

Tổng quan: Chỉ số chính (gom theo nguồn) · Biến động bất thường
GA4: Lưu lượng truy cập · Hiệu quả theo kênh · Traffic từ AI · Trang đích · Thiết bị
Search Console: Hiệu suất tìm kiếm · Phân bố thứ hạng · Cơ hội SEO · Từ khóa biến động · Thương hiệu và không thương hiệu
Facebook: Lượt xem · Người theo dõi · Bài đăng nổi bật · Giờ đăng hiệu quả
Instagram: Tổng quan Instagram

## Module Tiến độ thực hiện (Google Sheet tiến độ)

Nằm trong `app/Modules/Progress`. Nguồn dữ liệu → **Google Sheet tiến độ** (admin/manager): dán link chia sẻ, bấm Kiểm tra.

- Đọc bằng Google Sheets API với Service Account chung: chia sẻ file cho email Service Account (hoặc "Bất kỳ ai có đường liên kết"), và bật **Google Sheets API** trong Google Cloud project của Service Account.
- Một công ty kết nối được nhiều file (vd quý 1, quý 2). Nhập file nào chỉ thay dữ liệu của file đó; xoá file chỉ xoá dữ liệu của file đó.
- Chỉ đọc sheet có tên bắt đầu bằng "Timeline " (có dấu cách). Dòng tiêu đề tìm theo ô "STT" (ưu tiên A1:C5), hiểu tiêu đề 2 dòng (Dự kiến / Thực tế ở dòng trên), bỏ qua dòng nhóm và dòng tiêu đề lặp lại giữa file, lấy Kênh theo dòng trên khi ô bị gộp.
- Chọn cột theo từng sheet (tab); sheet cùng tiêu đề cột dùng chung cách chọn. Lưu bằng AJAX, một cột có thể dùng cho nhiều trường. Sheet để "Bỏ qua" bị khoá. Chỉ sheet đã lưu cách chọn cột mới được nhập. Mẫu cũ chỉ có một bộ Start/Deadline/KPIs: hệ thống để trống, người dùng chọn tay.
- Lưu vào `progress_tasks`: kênh, ngày bắt đầu/kết thúc/KPI dự kiến và thực tế, số ngày trễ, % hoàn thành (= KPI thực tế ÷ KPI dự kiến), trạng thái. Báo cáo ở menu trái **Tiến độ thực hiện** (chỉ hiện khi công ty đã kết nối).

## Module Radar (trend, đối thủ, gợi ý nội dung)

Toàn bộ nằm trong `app/Modules/Radar` (provider, config, migration, model, controller, view). Dữ liệu do chương trình
**lct-marketing-radar** (repo riêng, chạy trên PC hoặc VPS) thu thập và đẩy lên qua `/radar-api`, ký HMAC bằng `RADAR_SECRET`.

| | |
|---|---|
| Ai thấy | Quản trị viên: khu vực vận hành *Radar* (mọi ngành, mọi công ty). Khách: trang *Radar* của công ty khi công ty được bật module **và** `RADAR_CUSTOMER_ACCESS=true` |
| Admin xem | Dữ liệu thô từng nguồn (lọc, biểu đồ, xuất CSV), trend (ẩn/ghim), chấm điểm từng bước, ý tưởng, kế hoạch tháng, lần chạy, nhật ký AI kèm prompt và chi phí, trang Thử nghiệm, cấu hình ngành / nguồn 3 tầng / hồ sơ công ty |
| Cấu hình | `.env`: `RADAR_SECRET` (giống bên radar), `RADAR_CUSTOMER_ACCESS`, `RADAR_RAW_RETENTION_DAYS`, `RADAR_ALERT_EMAIL`; API key Anthropic nhập ở Radar → Cấu hình |
| Ngành mẫu | `php artisan db:seed --class="App\\Modules\\Radar\\Database\\RadarSeeder"` |
| Lệnh | `radar:prune` (xoá dữ liệu thô quá hạn, chạy hằng ngày), `radar:check-stale` (cảnh báo khi radar ngừng gửi, chạy mỗi giờ) |

## Module Plan Marketing (gói "Plan Marketing")

Nằm trong `app/Modules/MktPlan`. Quản lý lập kế hoạch marketing dài hạn (chọn 1–12 tháng, mặc định 6) cho khách: Facebook, LinkedIn trang công ty, Blog; khách duyệt và góp ý trên dashboard. Kế hoạch đầy đủ: Project "Mkt" → `claude/mkt-plan.md`.

| | |
|---|---|
| Bật cho công ty | Công ty → sửa → Gói đang dùng → **Plan Marketing**. Chưa bật thì không có menu, các trang trả 403 (staff) / 404 (khách) |
| Quy trình | Menu trái nhóm *Plan Marketing*, các bước: **Brief & persona → Kế hoạch → Chiến dịch → Lịch nội dung → Ngân sách → Duyệt & góp ý** |
| Brief | B2B/B2C, kênh, doanh nghiệp, CTA, năng lực sản xuất, giọng thương hiệu, trụ cột; 1–3 persona (popup), target Facebook/LinkedIn gợi ý từ persona. **AI điền sẵn** từ website, blog, số liệu Facebook/Search Console và câu trả lời của khách (chỉ điền ô trống, chưa lưu). **Link brief** công khai `/brief/{token}` cho khách tự điền (14 ngày, một lần) |
| Kế hoạch | Tạo: tên, tháng bắt đầu, độ dài 3/6/12 hoặc tuỳ chọn, mục tiêu *Định hướng* / *Có KPI*, ngân sách *Ước tính* / *Cố định*. AI chạy 3 bước (SOSTAC: tình hình + mục tiêu + KPI → chiến lược, chiến thuật, hành động, kiểm soát → chiến dịch Hero/Hub/Help). ≥ 6 tháng chia theo quý, ngắn hơn chia theo tháng. Mọi phần sửa được |
| Lịch nội dung | Từng tháng: code rải bài theo nhịp đăng (Facebook bài/tuần, LinkedIn bài/tuần, Blog bài/tháng), giờ đăng theo số liệu Facebook, tỷ lệ 70/20/10 (Facebook) và 4-1-1 (LinkedIn), phễu, trụ cột, chiến dịch; AI đặt chủ đề rồi viết nháp theo lô (khung AIDA/PAS; blog kèm title, meta description). Mỗi bài: sửa tay, **viết lại bằng AI** có ghi chú hoặc theo góp ý của khách, phiên bản cũ khôi phục được. Cảnh báo lệch tỷ lệ, trùng chủ đề trong 2 tuần |
| Ngân sách | Tính bằng code từ bảng đơn giá + benchmark (không do AI): sản xuất (tháng có lịch đếm bài thật, tháng chưa có thì ước theo nhịp) + quảng cáo (*Cố định*: ngân sách tháng − sản xuất, chia kênh × phễu, ước kết quả theo CPM/CPC/CPL; *Ước tính*: lead mục tiêu × CPL hoặc ngân sách nhập ở chiến dịch). Luôn là khoảng thấp – cao |
| Duyệt | Quản lý *Gửi khách duyệt* → khách thấy menu, duyệt cả kế hoạch hoặc duyệt / yêu cầu sửa từng chiến dịch, từng bài, bình luận (khách không sửa trực tiếp). Quản lý đánh dấu đã xử lý, *Gửi lại* (tăng số bản). Kế hoạch đã duyệt bị khoá, *Mở lại để sửa* |
| Xuất | PDF tài liệu (A4 dọc), PDF trình bày (A4 ngang): trang in, trình duyệt *In → Lưu thành PDF*. Lịch nội dung CSV (UTF-8, mở bằng Excel) |
| Cài đặt (Quản trị) | Cài đặt → Plan Marketing: model Gemini cho từng việc (viết bài / các bước có cấu trúc), trần chi phí ngày riêng, bảng đơn giá sản xuất, benchmark quảng cáo. API key Gemini dùng chung với Check SEO. Mọi lần gọi AI ghi vào `mkt_ai_calls` |
| `.env` (tuỳ chọn) | `MKTPLAN_GEMINI_WRITE_MODEL`, `MKTPLAN_GEMINI_MODEL`, `MKTPLAN_DAILY_BUDGET_USD` |

## Module Check SEO (check-seo.licortech.com)

Nằm trong `app/Modules/SeoCheck`. Công cụ công khai kiểm tra website có sẵn sàng cho Google và AI search (ChatGPT, Claude, Perplexity) không. Kế hoạch đầy đủ: Project "Mkt" → `claude/seo-check-plan.md`.

| | |
|---|---|
| Tên miền | `SEOCHECK_PUBLIC_DOMAIN` (mặc định `check-seo.licortech.com`). Trên tên miền này **chỉ** các trang check-seo chạy được (middleware `IsolateCheckSeoHost`); login, dashboard, admin, radar-api, cron… trả 404. `/check-seo` trên tên miền marketing chuyển 301 về đây |
| Chế độ | Tự nhận diện từ link: **Website** (robots.txt với từng bot AI, thử truy cập bằng User-Agent của bot để phát hiện tường lửa, sitemap, HTTPS, noindex, nội dung trong HTML thô, title/description/H1, schema Organization, trang Giới thiệu/Liên hệ/Chính sách) · **Bài viết** (canonical, độ dài, H2 dạng câu hỏi, bảng/danh sách, tác giả, ngày cập nhật, alt ảnh, link nội bộ, schema) · **Blog** (5 bài mới nhất, gộp theo tiêu chí) |
| Phần AI | Trang `/seo-check` trên tên miền marketing, chỉ Quản trị và Quản lý. Gemini chấm nội dung trang chủ hoặc từng bài, chỉ ra đoạn yếu kèm bản viết lại, câu hỏi còn thiếu, gợi ý title/description; và hỏi Gemini có tìm kiếm Google các câu khách hay hỏi để xem website có được trích dẫn không. API key và trần chi phí ngày: **Quản trị → Check SEO → Cấu hình AI** (`/admin/seo-check`), kèm nhật ký từng lần gọi và chi phí |
| Chạy từng bước | Trình duyệt gọi lần lượt `POST /checks/{uuid}/steps/{step}`, mỗi bước một request để không vượt giới hạn thời gian PHP |
| An toàn | `SafeFetcher` chỉ tải http/https cổng 80/443, chặn IP nội bộ (kể cả sau chuyển hướng), ghim IP đã kiểm tra, giới hạn 10 giây và 3 MB |
| Giới hạn | `SEOCHECK_PER_HOUR` / `SEOCHECK_PER_DAY` lượt mỗi IP; cùng tên miền trong 24 giờ thì dùng lại kết quả cũ |
| robots.txt | Không còn file tĩnh `public/robots.txt`; route `robots.txt` trả nội dung theo tên miền |

**Cài trên IONOS:** thêm subdomain `check-seo.licortech.com` trỏ vào cùng thư mục `limar/app/public`, bật SSL, thêm các biến `SEOCHECK_*` vào `limar/shared/.env`, rồi chạy `artisan optimize`.

## Lưu trữ và quy tắc ghi đè

Mọi số liệu lấy về được lưu vào MySQL (`metrics_daily`, `gsc_queries_daily`, `social_posts`, `social_post_metrics_daily`). Dashboard chỉ đọc từ DB, không gọi API trực tiếp.

API còn cập nhật số liệu vài ngày sau khi ngày kết thúc, nên mỗi nguồn có **cửa sổ ghi đè** (`config/integrations.php`):

| Nguồn | Ghi đè trong | Sau đó |
|---|---|---|
| GA4 | 3 ngày gần nhất | `is_final = 1`, không bao giờ ghi đè |
| Search Console | 5 ngày gần nhất (dữ liệu trễ 2–3 ngày) | như trên |
| Facebook / Instagram | 3 ngày; chỉ số từng bài theo dõi 28 ngày | như trên |

Lần đồng bộ đầu lấy lùi `SYNC_BACKFILL_DAYS` (mặc định 90) ngày. Nếu server ngừng vài ngày, lần chạy sau tự bù khoảng trống. Lịch chạy: 2:15 sáng và mỗi 3 giờ (`routes/console.php`).

Đồng bộ tay: `php artisan sources:sync {id?} --from=2026-01-01 --to=2026-01-31`

## Chạy ở máy local

```bash
composer install
npm install
cp .env.example .env            # sửa DB_*, có thể dùng DB_CONNECTION=sqlite
php artisan key:generate
php artisan migrate
php artisan db:seed              # admin ADMIN_EMAIL / ADMIN_PASSWORD (trống → in mật khẩu ngẫu nhiên) + Công ty Demo
npm run dev                     # terminal 1
php artisan serve --no-reload   # terminal 2 (Windows: --no-reload tránh lỗi "Failed to listen")
php artisan queue:work          # terminal 3: chạy đồng bộ dữ liệu ở chế độ nền (QUEUE_CONNECTION=database)
```

Test: `php artisan test` · Định dạng code: `vendor/bin/pint`

## Kết nối Google và Meta

Admin cấu hình **một lần** ở *Quản trị → Cài đặt*, sau đó mỗi công ty chỉ cần chọn property, site và Page — không đăng nhập từng tài khoản. Khách hàng chỉ xem dashboard.

**Google — Service Account (khuyên dùng):**
1. Google Cloud Console: bật **Google Analytics Data API**, **Google Analytics Admin API**, **Google Search Console API**.
2. IAM & Admin → Service Accounts → tạo service account → Keys → Add key → JSON. Tải file lên trang *Cài đặt*.
3. Với mỗi khách hàng: thêm email service account làm **Viewer** trong GA4 (Property access management) và làm người dùng **Restricted** trong Search Console.
4. Vào *Nguồn dữ liệu* của công ty, chọn property và site.

**Meta — System User token (khuyên dùng):**
1. Tạo app Meta (loại Business), xin quyền `pages_show_list`, `pages_read_engagement`, `read_insights`, `instagram_basic`, `instagram_manage_insights` (chỉ đọc Page đã chia sẻ với doanh nghiệp của bạn nên không cần App Review).
2. Business Settings → System users → tạo System User → Add assets: gán các Page của khách → Generate token (hạn *Never*). Dán token vào trang *Cài đặt*.
3. Khách hàng mới: gán Page của khách cho System User. Instagram được nhận tự động nếu Page đã liên kết tài khoản Instagram Business/Creator.

**Token Meta riêng (tuỳ chọn):** nếu Page của một khách nằm ở Business Manager khác, trong *Nguồn dữ liệu* của công ty đó có thể dán System User token riêng; token riêng được ưu tiên hơn token chung. Hướng dẫn từng bước cho admin nằm ở trang *Hướng dẫn* trong ứng dụng.

Danh sách metric nằm trong `config/integrations.php` để sửa nhanh khi API đổi (Meta đã thay "impressions" bằng "views" từ 15/11/2025). Metric bị API từ chối được bỏ qua và ghi vào lịch sử đồng bộ.

## Quy trình Git và deploy

- `main`: bản đang chạy trên production. Không commit thẳng.
- `claude`: nhánh phát triển. Mở Pull Request `claude → main`; GitHub Actions chạy test.
- Merge PR → Actions test lại rồi **tự deploy lên IONOS Web Hosting** qua SSH (giữ 3 bản cũ để quay lại).

### Chạy trên IONOS Web Hosting (hosting chia sẻ)

Hosting chia sẻ không có quyền root, nên app được chỉnh để không cần:
- **Không cần Supervisor:** cứ 5 phút một lần, có thứ gì đó gọi scheduler; scheduler xếp việc đồng bộ vào hàng chờ và xử lý hàng chờ.
  - Gói có Cron Job dạng lệnh: `/usr/bin/php8.3-cli ~/limar/app/artisan schedule:run` mỗi 5 phút.
  - Gói chỉ có cron dạng HTTP (như IONOS Web Hosting): đặt `CRON_TOKEN` trong `.env`, rồi dùng dịch vụ cron miễn phí bên ngoài (vd cron-job.org) gọi `https://<APP_URL>/cron/<CRON_TOKEN>` mỗi 5 phút.
- **Không cần symlink `public/storage`:** logo công ty được trả qua route `companies/{id}/logo`.
- **Không cần Composer/Node trên hosting:** GitHub Actions build sẵn `vendor` và `public/build` rồi đẩy lên.

Cấu trúc trên webspace:

```
limar/app/            bản đang chạy — tên miền trỏ vào limar/app/public
limar/releases/       3 bản cũ
limar/shared/.env     cấu hình production (tạo tay một lần)
limar/shared/storage  log, cache, logo (dùng chung giữa các bản)
```

Trên IONOS luôn gọi PHP có số phiên bản (`/usr/bin/php8.3-cli` hoặc `/usr/bin/php8.3` tuỳ ngày ký hợp đồng); lệnh `php` trần là bản rất cũ.

### Cấu hình GitHub

Settings → Secrets and variables → Actions:

| Loại | Tên | Giá trị |
|---|---|---|
| Secret | `SSH_HOST` | host SSH của webspace, ví dụ `access-5012345678.webspace-host.com` |
| Secret | `SSH_USER` | user SFTP/SSH chính, ví dụ `a1234567` |
| Secret | `SSH_PRIVATE_KEY` | private key; public key nằm trong `~/.ssh/authorized_keys` trên webspace |
| Secret | `SSH_PASSWORD` | chỉ cần nếu không dùng được SSH key (khi đó bỏ trống `SSH_PRIVATE_KEY`) |
| Secret | `SSH_KNOWN_HOSTS` | `ssh-keyscan <SSH_HOST>` |
| Variable | `APP_URL` | `https://dashboard.tenmien.vn` |
| Variable | `APP_DIR` | (tuỳ chọn) mặc định `limar` |
| Variable | `PHP_BIN` | (tuỳ chọn) mặc định tự tìm PHP 8.3 |

Sau lần deploy đầu: `cd ~/limar/app && /usr/bin/php8.3-cli artisan db:seed --force` để tạo admin từ `ADMIN_EMAIL` / `ADMIN_PASSWORD` và "Công ty Demo" với dữ liệu mẫu. Để trống `ADMIN_PASSWORD` thì lệnh in ra mật khẩu ngẫu nhiên.

**Quay lại bản trước:**

```bash
cd ~/limar && ls -1t releases/          # các bản cũ, mới nhất ở trên
mv app releases/broken-$(date +%s) && mv releases/<bản-cũ> app
cd app && /usr/bin/php8.3-cli artisan optimize
```

**Lưu ý:** không đổi `APP_KEY` trên production — token Google/Meta được mã hoá bằng khoá này.

## Thêm widget mới

1. Tạo class trong `app/Widgets/Types`, kế thừa `BaseWidget`, trả về mảng có `kind` (`kpis`, `line`, `bar`, `table`, `posts`, `heatmap`, `list`, `composite`).
2. Khai báo trong `app/Widgets/WidgetRegistry.php`.
3. Frontend tự vẽ theo `kind`, không cần sửa JavaScript.

### Traffic từ AI

Widget "Traffic từ AI" đọc hai chiều riêng `aiSessionSource` và `aiLandingPage` do `Ga4Syncer` lấy bằng report GA4 có bộ lọc: kênh `AI Assistant` (GA4 có từ 13/5/2026) **hoặc** nguồn khớp regex trong `config/integrations.php` → `ga4.ai.source_pattern` (bắt thêm Perplexity… đang nằm ở Referral). Click từ AI Overviews / AI Mode của Google vẫn là `google / organic`, không nằm trong số liệu này.

Sau khi deploy, lấy lùi dữ liệu cho các nguồn GA4 đã kết nối (ô cũ của chiều mới chưa bị khoá nên điền được):

```bash
php artisan sources:sync {id} --from=2026-05-13
```
