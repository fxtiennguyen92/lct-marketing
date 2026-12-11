<?php

namespace Database\Seeders;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use App\Models\Company;
use App\Models\DataSource;
use App\Models\SocialPost;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * "Công ty Demo" với 400 ngày dữ liệu mẫu (GA4, Search Console, Facebook, Instagram)
 * để xem thử giao diện khi chưa kết nối API thật. Không tạo tài khoản người dùng.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        mt_srand(42);

        $company = Company::updateOrCreate(['name' => 'Công ty Demo'], [
            'website' => 'https://demo.example.vn',
            'brand_keywords' => ['demo', 'lct'],
            'is_active' => true,
        ]);

        $days = CarbonPeriod::create(CarbonImmutable::today()->subDays(400), CarbonImmutable::today()->subDay());
        $final = CarbonImmutable::today()->subDays(3)->format('Y-m-d');

        $make = fn (Provider $p, string $name) => DataSource::updateOrCreate(
            ['company_id' => $company->id, 'provider' => $p],
            ['external_id' => 'demo-'.$p->value, 'name' => $name, 'status' => SourceStatus::Connected, 'last_synced_at' => now()->subMinutes(42)]
        );
        $ga = $make(Provider::Ga4, 'Demo — GA4');
        $gsc = $make(Provider::Gsc, 'sc-domain:demo.example.vn');
        $fb = $make(Provider::Facebook, 'Demo Fanpage');
        $ig = $make(Provider::Instagram, '@demo.vn');
        $ads = $make(Provider::GoogleAds, 'Demo Ads — 123-456-7890');
        $ads->update(['meta' => ['login_customer_id' => null, 'currency' => 'VND']]);

        foreach ([$ga, $gsc, $fb, $ig, $ads] as $s) {
            DB::table('metrics_daily')->where('data_source_id', $s->id)->delete();
            DB::table('gsc_queries_daily')->where('data_source_id', $s->id)->delete();
            $s->posts()->delete();
        }

        $rows = [];
        $push = function ($source, $date, $metric, $value, $dim = '', $dv = '') use (&$rows, $final) {
            $rows[] = [
                'data_source_id' => $source->id, 'date' => $date, 'metric' => $metric, 'dimension' => $dim,
                'dimension_value' => $dv, 'dimension_hash' => $dim === '' ? '' : md5($dv),
                'value' => round($value, 4), 'is_final' => $date <= $final, 'fetched_at' => now(),
            ];
            if (count($rows) >= 1000) {
                DB::table('metrics_daily')->insert($rows);
                $rows = [];
            }
        };

        $channels = ['Organic Search' => [0.42, 0.034], 'Direct' => [0.21, 0.028], 'Organic Social' => [0.17, 0.012], 'Referral' => [0.08, 0.041], 'Paid Search' => [0.07, 0.052], 'Email' => [0.05, 0.061]];
        $devices = ['mobile' => [0.68, 0.019], 'desktop' => [0.29, 0.042], 'tablet' => [0.03, 0.02]];
        $pages = ['/', '/san-pham', '/san-pham/dong-ho-thong-minh', '/blog/cach-chon-dong-ho', '/lien-he', '/khuyen-mai', '/blog/xu-huong-2026', '/gioi-thieu'];
        $aiSources = ['chatgpt.com' => 0.58, 'gemini.google.com' => 0.19, 'perplexity.ai' => 0.12, 'claude.ai' => 0.08, 'copilot.microsoft.com' => 0.03];
        $followers = 18400;
        // [loại, tỷ trọng chi phí, tỷ trọng chuyển đổi]
        $adsCampaigns = [
            'Search - Thương hiệu' => ['SEARCH', 0.12, 0.25], 'Search - Đồng hồ thông minh' => ['SEARCH', 0.33, 0.30],
            'PMax - Toàn bộ sản phẩm' => ['PERFORMANCE_MAX', 0.35, 0.35], 'Display - Remarketing' => ['DISPLAY', 0.10, 0.07],
            'YouTube - Ra mắt BST mùa đông' => ['VIDEO', 0.10, 0.03],
        ];
        // [từ khoá, tỷ trọng click, tỷ lệ chuyển đổi]
        $adsTerms = [
            ['đồng hồ thông minh', 0.14, 0.04], ['demo store', 0.09, 0.09], ['đồng hồ thông minh giá rẻ', 0.08, 0.02], ['mua đồng hồ trả góp', 0.05, 0.05],
            ['đồng hồ gps', 0.04, 0.03], ['đồng hồ trẻ em', 0.04, 0.015], ['đồng hồ thông minh cũ', 0.035, 0], ['cách sửa đồng hồ', 0.03, 0],
            ['đồng hồ nữ đẹp', 0.03, 0.02], ['đồng hồ thể thao chống nước', 0.025, 0.03], ['tải ứng dụng đồng hồ', 0.02, 0], ['khuyến mãi đồng hồ', 0.02, 0.05],
        ];

        $i = 0;
        foreach ($days as $day) {
            $d = $day->format('Y-m-d');
            $trend = 1 + $i / 900;
            $weekly = in_array($day->dayOfWeekIso, [6, 7]) ? 0.78 : 1.05;
            $spike = $i > 392 ? 1.38 : 1.0; // một đợt tăng gần đây để widget "bất thường" có dữ liệu
            $noise = fn ($a = 0.12) => 1 + (mt_rand(-1000, 1000) / 1000) * $a;

            $sessions = 1450 * $trend * $weekly * $spike * $noise();
            $users = $sessions * 0.78;
            $engaged = $sessions * (0.58 + mt_rand(-40, 40) / 1000);
            $conv = $sessions * 0.031 * $noise(0.25);
            foreach (['sessions' => $sessions, 'totalUsers' => $users, 'newUsers' => $users * 0.64, 'engagedSessions' => $engaged,
                'engagementRate' => $engaged / $sessions, 'keyEvents' => $conv, 'screenPageViews' => $sessions * 2.4,
                'userEngagementDuration' => $sessions * 74] as $m => $v) {
                $push($ga, $d, $m, in_array($m, ['engagementRate']) ? $v : round($v));
            }
            foreach ($channels as $ch => [$share, $cr]) {
                $s = round($sessions * $share * $noise(0.15));
                $push($ga, $d, 'sessions', $s, 'sessionDefaultChannelGroup', $ch);
                $push($ga, $d, 'keyEvents', round($s * $cr * $noise(0.4)), 'sessionDefaultChannelGroup', $ch);
            }
            // Traffic từ trợ lý AI: GA4 tách kênh "AI Assistant" từ 13/5/2026, tăng dần theo thời gian
            if ($d >= '2026-05-13') {
                $aiSessions = round($sessions * 0.018 * (1 + $i / 400) * $noise(0.3));
                $push($ga, $d, 'sessions', $aiSessions, 'sessionDefaultChannelGroup', 'AI Assistant');
                $push($ga, $d, 'engagedSessions', round($aiSessions * 0.71), 'sessionDefaultChannelGroup', 'AI Assistant');
                $push($ga, $d, 'keyEvents', round($aiSessions * 0.052 * $noise(0.5)), 'sessionDefaultChannelGroup', 'AI Assistant');
                foreach ($aiSources as $aiSrc => $aiShare) {
                    $s = round($aiSessions * $aiShare * $noise(0.2));
                    $push($ga, $d, 'sessions', $s, 'aiSessionSource', $aiSrc);
                    $push($ga, $d, 'engagedSessions', round($s * 0.7 * $noise(0.1)), 'aiSessionSource', $aiSrc);
                    $push($ga, $d, 'keyEvents', round($s * 0.05 * $noise(0.6)), 'aiSessionSource', $aiSrc);
                }
                foreach (array_slice($pages, 1, 5) as $k => $page) {
                    $s = round($aiSessions * (0.4 / ($k + 1)) * $noise(0.25));
                    $push($ga, $d, 'sessions', $s, 'aiLandingPage', $page);
                    $push($ga, $d, 'engagedSessions', round($s * 0.7), 'aiLandingPage', $page);
                    $push($ga, $d, 'keyEvents', round($s * 0.05 * $noise(0.6)), 'aiLandingPage', $page);
                }
            }
            // Theo giờ (120 ngày gần nhất): đông buổi tối, chuyển đổi tốt giờ trưa và tối
            if ($i > 400 - 120) {
                $curve = [0.6, 0.3, 0.2, 0.2, 0.3, 0.8, 1.6, 2.8, 3.9, 4.6, 5.0, 5.2, 5.6, 4.9, 4.6, 4.5, 4.4, 4.6, 5.3, 6.4, 7.6, 7.9, 6.2, 3.1];
                $crByHour = fn ($h) => in_array($h, [11, 12, 13, 20, 21]) ? 0.045 : ($h < 7 ? 0.012 : 0.028);
                $sum = array_sum($curve);
                foreach ($curve as $h => $w) {
                    $hs = round($sessions * $w / $sum * $noise(0.15));
                    $hh = sprintf('%02d', $h);
                    $push($ga, $d, 'sessions', $hs, 'hour', $hh);
                    $push($ga, $d, 'engagedSessions', round($hs * 0.58), 'hour', $hh);
                    $push($ga, $d, 'keyEvents', round($hs * $crByHour($h) * ($day->dayOfWeekIso >= 6 ? 0.8 : 1.1) * $noise(0.5)), 'hour', $hh);
                }
            }
            foreach ($devices as $dev => [$share, $cr]) {
                $s = round($sessions * $share * $noise(0.08));
                $push($ga, $d, 'sessions', $s, 'deviceCategory', $dev);
                $push($ga, $d, 'keyEvents', round($s * $cr * $noise(0.4)), 'deviceCategory', $dev);
            }
            foreach ($pages as $k => $page) {
                $s = round($sessions * (0.32 / ($k + 1)) * $noise(0.2));
                $push($ga, $d, 'sessions', $s, 'landingPage', $page);
                $push($ga, $d, 'engagedSessions', round($s * (0.45 + $k * 0.04)), 'landingPage', $page);
                $push($ga, $d, 'keyEvents', round($s * (0.05 - $k * 0.005) * $noise(0.5)), 'landingPage', $page);
            }

            if ($day->lte(CarbonImmutable::today()->subDays(3))) {
                $impr = 21000 * $trend * $weekly * $noise(0.1);
                $clicks = $impr * 0.041 * $noise(0.1);
                $push($gsc, $d, 'impressions', round($impr));
                $push($gsc, $d, 'clicks', round($clicks));
                $push($gsc, $d, 'ctr', $clicks / $impr);
                $push($gsc, $d, 'position', 12.4 - $i / 120 + mt_rand(-50, 50) / 100);
            }

            $views = 9200 * $trend * $noise(0.25) * ($day->dayOfWeekIso === 5 ? 1.4 : 1);
            $paid = $views * 0.18;
            $push($fb, $d, 'page_media_view', round($views));
            $push($fb, $d, 'page_media_view', round($views - $paid), 'is_from_ads', '0');
            $push($fb, $d, 'page_media_view', round($paid), 'is_from_ads', '1');
            $push($fb, $d, 'page_total_media_view_unique', round($views * 0.62));
            $push($fb, $d, 'page_post_engagements', round($views * 0.047 * $noise(0.3)));
            $fol = round(38 * $noise(0.5));
            $unf = round(9 * $noise(0.6));
            $followers += $fol - $unf;
            $push($fb, $d, 'page_daily_follows_unique', $fol);
            $push($fb, $d, 'page_daily_unfollows_unique', $unf);
            $push($fb, $d, 'page_follows', $followers);

            // Google Ads: chi phí VND, chiến dịch / loại / thiết bị cộng lại xấp xỉ tổng
            $adsDay = ['cost' => 2_800_000 * $trend * $weekly * $noise(0.15), 'impressions' => 42000 * $trend * $weekly * $noise(0.12)];
            $adsDay['clicks'] = $adsDay['impressions'] * 0.031 * $noise(0.1);
            $adsDay['conversions'] = $adsDay['clicks'] * 0.029 * $noise(0.3);
            $adsDay['conversions_value'] = $adsDay['conversions'] * 650_000 * $noise(0.2);
            foreach ($adsDay as $m => $v) {
                $push($ads, $d, $m, in_array($m, ['conversions', 'cost', 'conversions_value']) ? round($v, 2) : round($v));
            }
            $types = [];
            foreach ($adsCampaigns as $name => [$type, $costShare, $convShare]) {
                $c = ['cost' => $adsDay['cost'] * $costShare, 'impressions' => $adsDay['impressions'] * $costShare * ($type === 'DISPLAY' || $type === 'VIDEO' ? 2.5 : 0.7),
                    'clicks' => $adsDay['clicks'] * $costShare * ($type === 'DISPLAY' ? 0.6 : 1.05), 'conversions' => $adsDay['conversions'] * $convShare,
                    'conversions_value' => $adsDay['conversions_value'] * $convShare];
                foreach ($c as $m => $v) {
                    $v = round($v * $noise(0.1), 2);
                    $push($ads, $d, $m, $v, 'campaign', $name);
                    $types[$type][$m] = ($types[$type][$m] ?? 0) + $v;
                }
            }
            foreach ($types as $type => $c) {
                foreach ($c as $m => $v) {
                    $push($ads, $d, $m, $v, 'channel_type', $type);
                }
            }
            foreach (['MOBILE' => [0.62, 0.8], 'DESKTOP' => [0.33, 1.4], 'TABLET' => [0.05, 0.7]] as $dev => [$share, $cr]) {
                foreach (['cost' => $share, 'impressions' => $share, 'clicks' => $share, 'conversions' => $share * $cr, 'conversions_value' => $share * $cr] as $m => $k) {
                    $push($ads, $d, $m, round($adsDay[$m] * $k * $noise(0.08), 2), 'device', $dev);
                }
            }
            if ($i > 400 - 120) {
                foreach ($adsTerms as $ti => [$term, $share, $cr]) {
                    $clk = round($adsDay['clicks'] * $share * $noise(0.3));
                    $push($ads, $d, 'clicks', $clk, 'search_term', $term);
                    $push($ads, $d, 'impressions', round($clk * 14 * $noise(0.2)), 'search_term', $term);
                    $push($ads, $d, 'cost', round($clk * 2100 * (1 + $ti / 10) * $noise(0.15)), 'search_term', $term);
                    $conv = round($clk * $cr * $noise(0.6), 2);
                    $push($ads, $d, 'conversions', $conv, 'search_term', $term);
                    $push($ads, $d, 'conversions_value', round($conv * 650_000), 'search_term', $term);
                }
            }

            $igViews = 5400 * $trend * $noise(0.3);
            $push($ig, $d, 'views', round($igViews));
            $push($ig, $d, 'reach', round($igViews * 0.55));
            $push($ig, $d, 'profile_views', round($igViews * 0.03));
            $push($ig, $d, 'total_interactions', round($igViews * 0.06));
            $push($ig, $d, 'followers_count', 9200 + $i * 6);
            $i++;
        }
        if ($rows) {
            DB::table('metrics_daily')->insert($rows);
        }

        // Truy vấn GSC
        $queries = [
            ['đồng hồ thông minh', 3.2, 900], ['đồng hồ thông minh giá rẻ', 6.8, 620], ['demo store', 1.1, 300], ['cách chọn đồng hồ', 8.4, 480],
            ['đồng hồ chống nước', 11.2, 520], ['đồng hồ thể thao', 5.6, 410], ['lct demo', 1.3, 140], ['đồng hồ nam đẹp', 14.1, 760],
            ['xu hướng công nghệ 2026', 9.7, 350], ['đồng hồ trẻ em', 7.3, 280], ['vòng đeo tay sức khoẻ', 18.5, 390], ['đồng hồ gps', 4.6, 220],
            ['mua đồng hồ trả góp', 12.8, 180], ['đồng hồ nữ', 22.4, 600], ['khuyến mãi đồng hồ', 6.1, 160],
        ];
        $qrows = [];
        foreach (CarbonPeriod::create(CarbonImmutable::today()->subDays(120), CarbonImmutable::today()->subDays(3)) as $day) {
            $k = $day->diffInDays(CarbonImmutable::today()->subDays(120));
            foreach ($queries as $qi => [$q, $pos, $imp]) {
                $p = max(1, $pos - ($qi % 3 === 0 ? $k / 60 : -$k / 200) + mt_rand(-80, 80) / 100);
                $im = (int) round($imp / 7 * (1 + mt_rand(-200, 200) / 1000));
                $ctr = [1 => 0.3, 2 => 0.16, 3 => 0.11, 4 => 0.08, 5 => 0.06][(int) round($p)] ?? max(0.004, 0.06 - $p * 0.003);
                $qrows[] = [
                    'data_source_id' => $gsc->id, 'date' => $day->format('Y-m-d'), 'query' => $q, 'query_hash' => md5($q),
                    'clicks' => (int) round($im * $ctr * 0.8), 'impressions' => $im, 'ctr' => $ctr * 0.8, 'position' => round($p, 2),
                    'is_final' => $day->format('Y-m-d') <= $final, 'fetched_at' => now(),
                ];
            }
        }
        foreach (array_chunk($qrows, 1000) as $chunk) {
            DB::table('gsc_queries_daily')->insert($chunk);
        }

        // Bài đăng
        $messages = [
            'Ra mắt bộ sưu tập mùa đông với ưu đãi 20% cho 100 khách đầu tiên.',
            'Mẹo chọn dây đồng hồ phù hợp với cổ tay của bạn.',
            'Hậu trường buổi chụp hình sản phẩm mới tại Đà Lạt.',
            'Livestream giải đáp thắc mắc về bảo hành vào tối thứ 6.',
            'Khách hàng chia sẻ trải nghiệm sau 6 tháng sử dụng.',
            'Infographic: 5 tính năng sức khoẻ bạn nên bật ngay.',
            'Minigame cuối tuần, quà là một đồng hồ thông minh.',
            'Video so sánh hai mẫu bán chạy nhất tháng.',
        ];
        foreach ([$fb, $ig] as $src) {
            for ($n = 0; $n < 60; $n++) {
                $published = CarbonImmutable::today()->subDays(mt_rand(1, 110))->setTime([8, 11, 12, 19, 20, 21][mt_rand(0, 5)], mt_rand(0, 59));
                $post = SocialPost::create([
                    'data_source_id' => $src->id,
                    'external_id' => $src->provider->value.'-'.$n,
                    'type' => ['photo', 'video', 'reel', 'link'][mt_rand(0, 3)],
                    'message' => $messages[$n % count($messages)],
                    'published_at' => $published,
                ]);
                $boost = in_array($published->hour, [19, 20, 21]) ? 1.6 : 1;
                $views = (int) (mt_rand(1500, 14000) * $boost);
                DB::table('social_post_metrics_daily')->insert([
                    'social_post_id' => $post->id, 'date' => CarbonImmutable::today()->format('Y-m-d'),
                    'views' => $views, 'reach' => (int) ($views * 0.7), 'reactions' => (int) ($views * mt_rand(20, 60) / 1000 * $boost),
                    'comments' => (int) ($views * mt_rand(2, 10) / 1000), 'shares' => (int) ($views * mt_rand(1, 6) / 1000),
                    'clicks' => (int) ($views * 0.01), 'saves' => $src->provider === Provider::Instagram ? (int) ($views * 0.004) : 0,
                    'fetched_at' => now(),
                ]);
            }
        }

        $company->annotations()->delete();
        $company->annotations()->create(['date' => CarbonImmutable::today()->subDays(30), 'label' => 'Campaign Black Friday']);
        $company->annotations()->create(['date' => CarbonImmutable::today()->subDays(75), 'label' => 'Ra mắt website mới']);

        $company->dashboards()->delete();
        $company->load('dashboard');
        $company->getOrCreateDashboard()->appendProviderWidgets(Provider::GoogleAds);
    }
}
