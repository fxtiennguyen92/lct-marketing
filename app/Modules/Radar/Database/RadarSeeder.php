<?php

namespace App\Modules\Radar\Database;

use App\Modules\Radar\Models\Industry;
use App\Modules\Radar\Models\Source;
use Illuminate\Database\Seeder;

/**
 * Dữ liệu mẫu để bắt đầu: 3 ngành (mỹ phẩm, F&B, thời trang) kèm từ khoá, hashtag, mùa vụ,
 * và vài nguồn RSS báo chí ở tầng hệ thống. Chạy lại không nhân đôi.
 *
 *   php artisan db:seed --class="App\Modules\Radar\Database\RadarSeeder"
 */
class RadarSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->industries() as $data) {
            $sources = $data['sources'];
            unset($data['sources']);
            $industry = Industry::updateOrCreate(['slug' => $data['slug']], $data);
            foreach ($sources as $type => $values) {
                foreach ($values as $value) {
                    Source::firstOrCreate(['industry_id' => $industry->id, 'company_id' => null, 'type' => $type, 'value' => $value]);
                }
            }
        }

        foreach ([
            ['https://vnexpress.net/rss/kinh-doanh.rss', 'VnExpress Kinh doanh'],
            ['https://vnexpress.net/rss/doi-song.rss', 'VnExpress Đời sống'],
            ['https://tuoitre.vn/rss/kinh-doanh.rss', 'Tuổi Trẻ Kinh doanh'],
            ['https://thanhnien.vn/rss/kinh-te.rss', 'Thanh Niên Kinh tế'],
        ] as [$url, $label]) {
            Source::firstOrCreate(['industry_id' => null, 'company_id' => null, 'type' => 'rss', 'value' => $url], ['label' => $label]);
        }
    }

    private function industries(): array
    {
        $common = [
            ['name' => 'Ngày Phụ nữ Việt Nam', 'month' => 10, 'day' => 20, 'lead_days' => 21],
            ['name' => 'Quốc tế Phụ nữ', 'month' => 3, 'day' => 8, 'lead_days' => 21],
            ['name' => 'Valentine', 'month' => 2, 'day' => 14, 'lead_days' => 21],
            ['name' => 'Ngày đôi 11/11', 'month' => 11, 'day' => 11, 'lead_days' => 21],
            ['name' => 'Ngày đôi 12/12', 'month' => 12, 'day' => 12, 'lead_days' => 14],
            ['name' => 'Black Friday', 'month' => 11, 'day' => 27, 'lead_days' => 21],
            ['name' => 'Giáng sinh', 'month' => 12, 'day' => 24, 'lead_days' => 21],
        ];

        return [
            [
                'slug' => 'my-pham',
                'name' => 'Mỹ phẩm và chăm sóc cá nhân',
                'description' => 'Mỹ phẩm, chăm sóc da, chăm sóc tóc, nước hoa. Khách chủ yếu nữ 18–35, mua nhiều trên TikTok Shop và Shopee, tin review và KOC.',
                'seasonal_events' => array_merge($common, [['name' => 'Mùa hè (chống nắng)', 'month' => 5, 'day' => 1, 'lead_days' => 30]]),
                'banned_terms' => ['trị mụn dứt điểm', 'chữa', 'điều trị', 'tốt nhất', 'số 1', 'cam kết 100%', 'trắng bật tông'],
                'content_formats' => ['Before/after (thận trọng với luật)', 'Review chân thật', 'Routine buổi sáng/tối', 'Unbox', 'Livestream bán hàng'],
                'sources' => [
                    'keyword' => ['kem chống nắng', 'serum', 'sữa rửa mặt', 'dưỡng da', 'son môi', 'skincare'],
                    'hashtag' => ['skincare', 'duongda', 'reviewmypham', 'skincareroutine', 'lamdep'],
                    'ad_query' => ['kem chống nắng', 'serum'],
                    'cc_industry' => ['Beauty & Personal Care'],
                ],
            ],
            [
                'slug' => 'fnb',
                'name' => 'Ăn uống (F&B)',
                'description' => 'Quán ăn, quán cà phê, tiệm bánh, đồ uống, đồ ăn vặt. Kinh doanh theo khu vực, khách tìm "quán … gần đây", rất nhạy với trend món mới.',
                'seasonal_events' => array_merge($common, [
                    ['name' => 'Trung thu', 'month' => 9, 'day' => null, 'lead_days' => 30],
                    ['name' => 'Tết Nguyên đán', 'month' => 1, 'day' => null, 'lead_days' => 45],
                ]),
                'banned_terms' => ['chữa bệnh', 'giảm cân thần tốc', 'tốt nhất', 'số 1'],
                'content_formats' => ['Video làm món', 'Khách thưởng thức', 'Review quán', 'Món mới trong tuần', 'Hậu trường bếp'],
                'sources' => [
                    'keyword' => ['bánh kem', 'trà sữa', 'cà phê', 'quán ăn ngon', 'đồ ăn vặt'],
                    'hashtag' => ['ancungtiktok', 'reviewanngon', 'monngonmoingay', 'foodtiktok'],
                    'ad_query' => ['trà sữa', 'bánh kem'],
                    'cc_industry' => ['Food & Beverage'],
                ],
            ],
            [
                'slug' => 'thoi-trang',
                'name' => 'Thời trang',
                'description' => 'Quần áo, giày dép, phụ kiện. Bán qua Facebook, TikTok Shop, Shopee; trend phối đồ và âm nhạc thay đổi nhanh.',
                'seasonal_events' => array_merge($common, [
                    ['name' => 'Tựu trường', 'month' => 8, 'day' => 15, 'lead_days' => 30],
                    ['name' => 'Tết Nguyên đán', 'month' => 1, 'day' => null, 'lead_days' => 45],
                ]),
                'banned_terms' => ['rẻ nhất', 'tốt nhất', 'số 1', 'hàng hiệu chính hãng 100%'],
                'content_formats' => ['Phối đồ (outfit)', 'Try-on', 'Biến hình (transition)', 'Unbox', 'Livestream'],
                'sources' => [
                    'keyword' => ['áo khoác', 'váy', 'quần jean', 'giày sneaker', 'phối đồ'],
                    'hashtag' => ['outfit', 'phoido', 'ootd', 'thoitrang'],
                    'ad_query' => ['áo khoác', 'váy'],
                    'cc_industry' => ['Apparel & Accessories'],
                ],
            ],
        ];
    }
}
