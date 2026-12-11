<?php

namespace App\Widgets;

use App\Enums\Channel;
use App\Enums\Provider;

/**
 * Danh mục widget. Thêm widget mới:
 *  1. Tạo class trong app/Widgets/Types kế thừa BaseWidget
 *  2. Khai báo ở đây
 * Frontend vẽ theo "kind" trong dữ liệu trả về, không cần sửa JS cho mỗi widget.
 */
class WidgetRegistry
{
    public static function all(): array
    {
        return [
            'kpi_overview' => [
                'title' => 'Chỉ số chính',
                'description' => 'Các chỉ số quan trọng nhất, gom theo nguồn (GA4, Search Console, Ads…), so với kỳ trước. Trên dashboard kênh chỉ hiện nguồn của kênh đó.',
                'provider' => null,
                'group' => 'Tổng quan',
                'class' => Types\KpiOverview::class,
                'w' => 12, 'h' => 5, 'min_w' => 4, 'min_h' => 2,
            ],
            'anomalies' => [
                'title' => 'Biến động bất thường',
                'description' => 'Các chỉ số lệch mạnh so với 28 ngày trước đó. Trên dashboard kênh chỉ xét nguồn của kênh đó.',
                'provider' => null,
                'group' => 'Tổng quan',
                'class' => Types\Anomalies::class,
                'w' => 4, 'h' => 5, 'min_w' => 3, 'min_h' => 3,
            ],
            'ga4_traffic' => [
                'title' => 'Lưu lượng truy cập',
                'description' => 'Phiên, người dùng và chuyển đổi theo ngày.',
                'provider' => Provider::Ga4,
                'group' => 'Website (GA4)',
                'class' => Types\Ga4Traffic::class,
                'w' => 8, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'ga4_channels' => [
                'title' => 'Hiệu quả theo kênh',
                'description' => 'Tỷ trọng phiên so với tỷ trọng chuyển đổi của từng kênh.',
                'provider' => Provider::Ga4,
                'group' => 'Website (GA4)',
                'class' => Types\Ga4Channels::class,
                'w' => 4, 'h' => 5, 'min_w' => 3, 'min_h' => 4,
            ],
            'ga4_ai_traffic' => [
                'title' => 'Traffic từ AI',
                'description' => 'Phiên đến từ ChatGPT, Gemini, Claude, Perplexity…: xu hướng, nền tảng và chất lượng so với Organic Search.',
                'provider' => Provider::Ga4,
                'group' => 'Website (GA4)',
                'class' => Types\Ga4AiTraffic::class,
                'w' => 6, 'h' => 7, 'min_w' => 4, 'min_h' => 6,
            ],
            'ga4_hours' => [
                'title' => 'Giờ truy cập hiệu quả',
                'description' => 'Khung giờ và ngày trong tuần khách vào website nhiều nhất và có tỷ lệ chuyển đổi cao nhất.',
                'provider' => Provider::Ga4,
                'group' => 'Website (GA4)',
                'class' => Types\Ga4Hours::class,
                'w' => 6, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'ga4_landing_pages' => [
                'title' => 'Trang đích',
                'description' => 'Phiên, tỷ lệ tương tác và chuyển đổi theo trang đích.',
                'provider' => Provider::Ga4,
                'group' => 'Website (GA4)',
                'class' => Types\Ga4LandingPages::class,
                'w' => 6, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'ga4_devices' => [
                'title' => 'Thiết bị',
                'description' => 'Phiên và tỷ lệ chuyển đổi theo thiết bị.',
                'provider' => Provider::Ga4,
                'group' => 'Website (GA4)',
                'class' => Types\Ga4Devices::class,
                'w' => 4, 'h' => 4, 'min_w' => 3, 'min_h' => 3,
            ],
            'gsc_performance' => [
                'title' => 'Hiệu suất tìm kiếm',
                'description' => 'Lượt nhấp, lượt hiển thị và vị trí trung bình trên Google.',
                'provider' => Provider::Gsc,
                'group' => 'SEO (Search Console)',
                'class' => Types\GscPerformance::class,
                'w' => 8, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'gsc_rank_buckets' => [
                'title' => 'Phân bố thứ hạng',
                'description' => 'Số từ khóa ở top 3, top 10, top 20, so với kỳ trước.',
                'provider' => Provider::Gsc,
                'group' => 'SEO (Search Console)',
                'class' => Types\GscRankBuckets::class,
                'w' => 4, 'h' => 5, 'min_w' => 3, 'min_h' => 4,
            ],
            'gsc_opportunities' => [
                'title' => 'Cơ hội SEO',
                'description' => 'Từ khóa ở vị trí 4–15 có nhiều lượt hiển thị nhưng CTR thấp.',
                'provider' => Provider::Gsc,
                'group' => 'SEO (Search Console)',
                'class' => Types\GscOpportunities::class,
                'w' => 6, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'gsc_movers' => [
                'title' => 'Từ khóa biến động',
                'description' => 'Từ khóa tăng hoặc giảm lượt nhấp nhiều nhất so với kỳ trước.',
                'provider' => Provider::Gsc,
                'group' => 'SEO (Search Console)',
                'class' => Types\GscMovers::class,
                'w' => 6, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'gsc_brand_split' => [
                'title' => 'Thương hiệu và không thương hiệu',
                'description' => 'Lượt nhấp từ truy vấn chứa tên thương hiệu so với phần còn lại.',
                'provider' => Provider::Gsc,
                'group' => 'SEO (Search Console)',
                'class' => Types\GscBrandSplit::class,
                'w' => 6, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'ads_performance' => [
                'title' => 'Hiệu quả Google Ads',
                'description' => 'Chi phí, click, chuyển đổi theo ngày; CTR, CPC, CPA, ROAS so với kỳ trước.',
                'provider' => Provider::GoogleAds,
                'group' => 'Quảng cáo (Google Ads)',
                'class' => Types\AdsPerformance::class,
                'w' => 8, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'ads_campaign_types' => [
                'title' => 'Loại chiến dịch Ads',
                'description' => 'Tỷ trọng chi phí so với tỷ trọng chuyển đổi: Tìm kiếm, Performance Max, Hiển thị, Video…',
                'provider' => Provider::GoogleAds,
                'group' => 'Quảng cáo (Google Ads)',
                'class' => Types\AdsCampaignTypes::class,
                'w' => 4, 'h' => 5, 'min_w' => 3, 'min_h' => 4,
            ],
            'ads_campaigns' => [
                'title' => 'Chiến dịch Google Ads',
                'description' => 'Chi phí, click, chuyển đổi, CPA và ROAS của từng chiến dịch.',
                'provider' => Provider::GoogleAds,
                'group' => 'Quảng cáo (Google Ads)',
                'class' => Types\AdsCampaigns::class,
                'w' => 12, 'h' => 5, 'min_w' => 6, 'min_h' => 4,
            ],
            'ads_search_terms' => [
                'title' => 'Từ khoá tìm kiếm trên Ads',
                'description' => 'Từ khoá khách thực sự gõ trước khi bấm quảng cáo, và phần chi phí chưa ra chuyển đổi.',
                'provider' => Provider::GoogleAds,
                'group' => 'Quảng cáo (Google Ads)',
                'class' => Types\AdsSearchTerms::class,
                'w' => 7, 'h' => 6, 'min_w' => 4, 'min_h' => 4,
            ],
            'ads_devices' => [
                'title' => 'Thiết bị trên Ads',
                'description' => 'Chi phí, tỷ lệ chuyển đổi và CPA theo điện thoại, máy tính, máy tính bảng.',
                'provider' => Provider::GoogleAds,
                'group' => 'Quảng cáo (Google Ads)',
                'class' => Types\AdsDevices::class,
                'w' => 5, 'h' => 6, 'min_w' => 3, 'min_h' => 3,
            ],
            'fb_views' => [
                'title' => 'Lượt xem Facebook',
                'description' => 'Lượt xem và người xem nội dung của Page theo ngày.',
                'provider' => Provider::Facebook,
                'group' => 'Facebook',
                'class' => Types\FbViews::class,
                'w' => 8, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'fb_followers' => [
                'title' => 'Người theo dõi Facebook',
                'description' => 'Theo dõi mới, bỏ theo dõi và tăng ròng.',
                'provider' => Provider::Facebook,
                'group' => 'Facebook',
                'class' => Types\FbFollowers::class,
                'w' => 4, 'h' => 5, 'min_w' => 3, 'min_h' => 4,
            ],
            'fb_top_posts' => [
                'title' => 'Bài đăng Facebook nổi bật',
                'description' => 'Bài có tương tác cao nhất trong kỳ.',
                'provider' => Provider::Facebook,
                'group' => 'Facebook',
                'class' => Types\FbTopPosts::class,
                'w' => 6, 'h' => 6, 'min_w' => 4, 'min_h' => 4,
            ],
            'fb_heatmap' => [
                'title' => 'Giờ đăng hiệu quả',
                'description' => 'Tỷ lệ tương tác trung bình theo ngày trong tuần và giờ đăng.',
                'provider' => Provider::Facebook,
                'group' => 'Facebook',
                'class' => Types\FbHeatmap::class,
                'w' => 6, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'fb_content_types' => [
                'title' => 'Lượt xem theo loại nội dung',
                'description' => 'Reels, video, ảnh, liên kết: loại nào được xem nhiều và hiệu quả nhất.',
                'provider' => Provider::Facebook,
                'group' => 'Facebook',
                'class' => Types\FbContentTypes::class,
                'w' => 6, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'fb_audience_split' => [
                'title' => 'Người theo dõi và chưa theo dõi',
                'description' => 'Lượt xem từ người đã theo dõi Page so với người chưa theo dõi.',
                'provider' => Provider::Facebook,
                'group' => 'Facebook',
                'class' => Types\FbAudienceSplit::class,
                'w' => 6, 'h' => 5, 'min_w' => 4, 'min_h' => 4,
            ],
            'ig_overview' => [
                'title' => 'Instagram',
                'description' => 'Lượt xem, tiếp cận, người theo dõi và bài nổi bật.',
                'provider' => Provider::Instagram,
                'group' => 'Instagram',
                'class' => Types\IgOverview::class,
                'w' => 12, 'h' => 6, 'min_w' => 6, 'min_h' => 5,
            ],
        ];
    }

    public static function get(string $type): ?array
    {
        return static::all()[$type] ?? null;
    }

    public static function exists(string $type): bool
    {
        return isset(static::all()[$type]);
    }

    public static function make(string $type): ?BaseWidget
    {
        $def = static::get($type);

        return $def ? app($def['class']) : null;
    }

    /** Bố cục mặc định khi tạo dashboard cho công ty mới. */
    public static function defaultLayout(): array
    {
        return [
            ['type' => 'kpi_overview', 'x' => 0, 'y' => 0, 'w' => 12, 'h' => 5],
            ['type' => 'ga4_traffic', 'x' => 0, 'y' => 5, 'w' => 8, 'h' => 5],
            ['type' => 'anomalies', 'x' => 8, 'y' => 5, 'w' => 4, 'h' => 5],
            ['type' => 'gsc_performance', 'x' => 0, 'y' => 10, 'w' => 8, 'h' => 5],
            ['type' => 'ga4_channels', 'x' => 8, 'y' => 10, 'w' => 4, 'h' => 5],
            ['type' => 'gsc_opportunities', 'x' => 0, 'y' => 15, 'w' => 6, 'h' => 5],
            ['type' => 'gsc_rank_buckets', 'x' => 6, 'y' => 15, 'w' => 6, 'h' => 5],
            ['type' => 'fb_views', 'x' => 0, 'y' => 20, 'w' => 8, 'h' => 5],
            ['type' => 'fb_followers', 'x' => 8, 'y' => 20, 'w' => 4, 'h' => 5],
            ['type' => 'fb_top_posts', 'x' => 0, 'y' => 25, 'w' => 6, 'h' => 6],
            ['type' => 'fb_heatmap', 'x' => 6, 'y' => 25, 'w' => 6, 'h' => 6],
            ['type' => 'fb_content_types', 'x' => 0, 'y' => 31, 'w' => 6, 'h' => 5],
            ['type' => 'fb_audience_split', 'x' => 6, 'y' => 31, 'w' => 6, 'h' => 5],
            ['type' => 'ga4_hours', 'x' => 0, 'y' => 36, 'w' => 6, 'h' => 5],
        ];
    }

    /**
     * Bố cục mặc định của dashboard một kênh: Chỉ số chính (chỉ nguồn của kênh) ở đầu,
     * rồi mọi widget của các nguồn thuộc kênh theo thứ tự trong danh mục, xếp lần lượt từng hàng 12 cột.
     * Hàng còn thừa chỗ thì widget cuối hàng được kéo rộng ra cho kín.
     */
    public static function channelLayout(Channel $channel): array
    {
        $providers = $channel->providers();
        $types = array_keys(array_filter(static::all(), fn ($def) => in_array($def['provider'], $providers, true)));
        // Một kênh có tối đa 2 nguồn → các khối chỉ số nằm trên một hàng, thấp hơn dashboard tổng
        $items = [['type' => 'kpi_overview', 'x' => 0, 'y' => 0, 'w' => 12, 'h' => 3]];
        $y = $items[0]['h'];
        $row = [];

        // Đóng một hàng: widget cuối kéo rộng cho kín 12 cột, mọi widget trong hàng cao bằng nhau
        $flush = function () use (&$row, &$items, &$y) {
            if (! $row) {
                return;
            }
            $used = array_sum(array_column($row, 'w'));
            $row[count($row) - 1]['w'] += 12 - $used;
            $h = max(array_column($row, 'h'));
            foreach ($row as $item) {
                $items[] = ['h' => $h] + $item;
            }
            $y += $h;
            $row = [];
        };

        foreach ($types as $type) {
            $def = static::get($type);
            $x = array_sum(array_column($row, 'w'));
            if ($x + $def['w'] > 12) {
                $flush();
                $x = 0;
            }
            $row[] = ['type' => $type, 'x' => $x, 'y' => $y, 'w' => $def['w'], 'h' => $def['h']];
        }
        $flush();

        return $items;
    }

    /**
     * Cụm widget thêm vào cuối dashboard khi một nguồn được kết nối lần đầu (y tính từ cuối dashboard).
     * Nguồn đã nằm trong bố cục mặc định thì không cần.
     */
    public static function providerLayout(Provider $provider): array
    {
        return match ($provider) {
            Provider::GoogleAds => [
                ['type' => 'ads_performance', 'x' => 0, 'y' => 0, 'w' => 8, 'h' => 5],
                ['type' => 'ads_campaign_types', 'x' => 8, 'y' => 0, 'w' => 4, 'h' => 5],
                ['type' => 'ads_campaigns', 'x' => 0, 'y' => 5, 'w' => 12, 'h' => 5],
                ['type' => 'ads_search_terms', 'x' => 0, 'y' => 10, 'w' => 7, 'h' => 6],
                ['type' => 'ads_devices', 'x' => 7, 'y' => 10, 'w' => 5, 'h' => 6],
            ],
            default => [],
        };
    }

    /**
     * Danh mục cho hộp thoại "Thêm widget", nhóm theo nguồn.
     * Dashboard kênh: chỉ widget tổng quan và widget của nguồn thuộc kênh.
     */
    public static function catalog(?Channel $channel = null): array
    {
        $out = [];
        foreach (static::all() as $type => $def) {
            if ($channel && $def['provider'] && ! in_array($def['provider'], $channel->providers(), true)) {
                continue;
            }
            $out[$def['group']][] = [
                'type' => $type,
                'title' => $def['title'],
                'description' => $def['description'],
                'provider' => $def['provider']?->value,
            ];
        }

        return $out;
    }
}
