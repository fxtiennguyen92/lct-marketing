# LicorMarketing (LiMar)

Dashboard marketing đa khách hàng: gom số liệu **Google Analytics 4**, **Google Search Console**, **Facebook Page** và **Instagram** của từng công ty vào một màn hình, lưu lại theo ngày để xem lịch sử.

- Laravel 12 · PHP 8.3 · MySQL 8
- Blade + Alpine.js + Gridstack.js (kéo thả widget) + Apache ECharts (biểu đồ)
- Tailwind CSS 4, font Be Vietnam Pro, bảng màu "Midnight và Cyan", sáng/tối
- Toàn bộ thư viện là mã nguồn mở, miễn phí

## Tính năng

| | |
|---|---|
| Phân quyền | **Quản trị / Quản lý**: xem mọi công ty, kết nối nguồn dữ liệu, quản lý user. **Người dùng**: chỉ xem các công ty được gán; có nhiều công ty thì chọn sau khi đăng nhập. |
| Dashboard | Một dashboard cho mỗi công ty. Menu Widget để thêm và chỉnh sửa; nhấn giữ widget để vào chế độ chỉnh sửa (kéo thả, đổi kích thước, gỡ); bố cục tự lưu. Mobile tự xếp 1 cột. Ba bảng màu A/B/C, sáng/tối; lựa chọn bảng màu được lưu cho tài khoản khách hàng. |
| Khoảng thời gian | 7 ngày, 1/3/6 tháng, 1 năm hoặc tuỳ chọn; xem theo ngày, tuần, tháng; so với kỳ trước hoặc cùng kỳ năm trước. |
| Kiểm tra kết nối | Nút "Kiểm tra kết nối" gọi thử API. Widget của nguồn chưa sẵn sàng hiện lý do và nút kết nối. |
| Instagram | Tự phát hiện tài khoản Instagram Business/Creator liên kết với Page. Không có → widget báo "không khả dụng". |
| Ghi chú sự kiện | Đánh dấu mốc (ra mắt web, chạy campaign…) hiện trên mọi biểu đồ theo ngày. |

### Widget có sẵn

Tổng quan: Chỉ số chính · Biến động bất thường
GA4: Lưu lượng truy cập · Hiệu quả theo kênh · Trang đích · Thiết bị
Search Console: Hiệu suất tìm kiếm · Phân bố thứ hạng · Cơ hội SEO · Từ khóa biến động · Thương hiệu và không thương hiệu
Facebook: Lượt xem · Người theo dõi · Bài đăng nổi bật · Giờ đăng hiệu quả
Instagram: Tổng quan Instagram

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
php artisan storage:link         # để hiển thị logo công ty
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
1. Tạo app Meta (loại Business), xin quyền `pages_show_list`, `pages_read_engagement`, `read_insights`, `instagram_basic`, `instagram_manage_insights` (App Review + Business Verification).
2. Business Settings → System users → tạo System User → Add assets: gán các Page của khách → Generate token (hạn *Never*). Dán token vào trang *Cài đặt*.
3. Khách hàng mới: gán Page của khách cho System User. Instagram được nhận tự động nếu Page đã liên kết tài khoản Instagram Business/Creator.

**Token Meta riêng (tuỳ chọn):** nếu Page của một khách nằm ở Business Manager khác, trong *Nguồn dữ liệu* của công ty đó có thể dán System User token riêng; token riêng được ưu tiên hơn token chung. Hướng dẫn từng bước cho admin nằm ở trang *Hướng dẫn* trong ứng dụng.

Danh sách metric nằm trong `config/integrations.php` để sửa nhanh khi API đổi (Meta đã thay "impressions" bằng "views" từ 15/11/2025). Metric bị API từ chối được bỏ qua và ghi vào lịch sử đồng bộ.

## Quy trình Git và deploy

- `main`: bản đang chạy trên production. Không commit thẳng.
- `claude`: nhánh phát triển. Mở Pull Request `claude → main`; GitHub Actions chạy test.
- Merge PR → Actions test lại rồi **tự deploy lên IONOS VPS** (zero-downtime, giữ 5 bản để rollback).

### Cài server lần đầu (IONOS VPS, Ubuntu 24.04, tối thiểu 2 GB RAM)

```bash
scp deploy/server-setup.sh root@<ip>:/root/
ssh root@<ip> "DOMAIN=dashboard.lct.vn EMAIL=admin@lct.vn DB_PASSWORD='...' bash /root/server-setup.sh"
```

Script cài Nginx, PHP 8.3, MySQL 8, Supervisor (2 queue worker), cron scheduler, SSL Let's Encrypt, firewall và backup DB hằng ngày.

### Cấu hình GitHub

Settings → Environments → `production`:

| Loại | Tên | Giá trị |
|---|---|---|
| Secret | `SSH_HOST` | IP của VPS |
| Secret | `SSH_USER` | `deploy` |
| Secret | `SSH_PRIVATE_KEY` | private key ed25519 (public key dán vào `/home/deploy/.ssh/authorized_keys`) |
| Secret | `SSH_KNOWN_HOSTS` | `ssh-keyscan -t ed25519 <ip>` |
| Variable | `APP_PATH` | `/var/www/lct-marketing` |
| Variable | `APP_URL` | `https://dashboard.lct.vn` |

Sau lần deploy đầu: `cd /var/www/lct-marketing/current && php artisan db:seed --force` để tạo admin từ `ADMIN_EMAIL` / `ADMIN_PASSWORD` và "Công ty Demo" với dữ liệu mẫu. Để trống `ADMIN_PASSWORD` thì lệnh in ra mật khẩu ngẫu nhiên — đăng nhập rồi đổi ở trang Tài khoản.

**Rollback:** `ln -sfn /var/www/lct-marketing/releases/<bản-trước> /var/www/lct-marketing/current && sudo systemctl reload php8.3-fpm && php artisan queue:restart`

**Lưu ý:** không đổi `APP_KEY` trên production — token Google/Meta được mã hoá bằng khoá này.

## Thêm widget mới

1. Tạo class trong `app/Widgets/Types`, kế thừa `BaseWidget`, trả về mảng có `kind` (`kpis`, `line`, `bar`, `table`, `posts`, `heatmap`, `list`, `composite`).
2. Khai báo trong `app/Widgets/WidgetRegistry.php`.
3. Frontend tự vẽ theo `kind`, không cần sửa JavaScript.
