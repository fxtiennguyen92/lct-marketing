<?php

namespace App\Integrations;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use App\Integrations\Google\GoogleAdsApi;
use App\Integrations\Google\GoogleApi;
use App\Integrations\Google\ServiceAccount;
use App\Integrations\Meta\MetaApi;
use App\Integrations\Sync\GoogleAdsSyncer;
use App\Models\DataSource;
use Throwable;

/**
 * Gọi thử API với chi phí nhỏ nhất để xác nhận token còn hiệu lực
 * và tài khoản còn quyền truy cập nguồn dữ liệu.
 */
class ConnectionTester
{
    public function __construct(private GoogleApi $google, private MetaApi $meta, private ServiceAccount $serviceAccount, private GoogleAdsApi $ads) {}

    /** @return array{ok: bool, status: string, message: string} */
    public function test(DataSource $source): array
    {
        if ($source->isDemo()) {
            return ['ok' => true, 'status' => $source->status->value, 'label' => $source->status->label(), 'message' => 'Nguồn dữ liệu mẫu.'];
        }

        $source->loadMissing('connection');

        $isGoogle = $source->provider->connectionProvider() === 'google';
        if ($isGoogle && ! $this->serviceAccount->configured()) {
            return $this->save($source, SourceStatus::NeedsAuth, 'Chưa cấu hình Service Account Google (Quản trị → Cài đặt).');
        }
        if (! $isGoogle && $source->external_id && ! $source->page_token) {
            return $this->save($source, SourceStatus::NeedsAuth, 'Thiếu token Page. Chọn lại Page sau khi cấu hình token Meta.');
        }
        if (! $source->external_id) {
            return $this->save($source, $source->provider === Provider::Instagram ? SourceStatus::Unavailable : SourceStatus::Pending,
                $source->provider === Provider::Instagram ? 'Page chưa liên kết tài khoản Instagram Business/Creator.' : 'Chưa chọn tài khoản.');
        }

        try {
            $message = match ($source->provider) {
                Provider::Ga4 => $this->testGa4($source),
                Provider::Gsc => $this->testGsc($source),
                Provider::GoogleAds => $this->testGoogleAds($source),
                Provider::Facebook => $this->testFacebook($source),
                Provider::Instagram => $this->testInstagram($source),
            };

            return $this->save($source, SourceStatus::Connected, $message);
        } catch (IntegrationException $e) {
            return $this->save($source, $e->needsReauth ? SourceStatus::NeedsAuth : SourceStatus::Error, $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return $this->save($source, SourceStatus::Error, 'Không kết nối được: '.$e->getMessage());
        }
    }

    private function testGa4(DataSource $s): string
    {
        $r = $this->google->ga4RunReport($s->external_id, [
            'dateRanges' => [['startDate' => '7daysAgo', 'endDate' => 'yesterday']],
            'metrics' => [['name' => 'sessions']],
        ]);

        return 'GA4 phản hồi. Phiên 7 ngày qua: '.number_format((float) ($r['rows'][0]['metricValues'][0]['value'] ?? 0), 0, ',', '.');
    }

    private function testGsc(DataSource $s): string
    {
        $rows = $this->google->gscQuery($s->external_id, [
            'startDate' => now()->subDays(9)->format('Y-m-d'),
            'endDate' => now()->subDays(3)->format('Y-m-d'),
            'rowLimit' => 1,
        ]);

        return 'Search Console phản hồi. Lượt nhấp 7 ngày: '.number_format((float) ($rows[0]['clicks'] ?? 0), 0, ',', '.');
    }

    private function testGoogleAds(DataSource $s): string
    {
        if (GoogleAdsSyncer::viaGa4($s)) {
            $r = app(GoogleAdsSyncer::class)->ga4Check(substr($s->external_id, 4));
            if ($r['cost'] <= 0 && $r['clicks'] <= 0) {
                throw new IntegrationException('GA4 đọc được nhưng chưa có số liệu Google Ads trong 30 ngày qua. Kiểm tra GA4 → Quản trị → Đường liên kết sản phẩm → Liên kết với Google Ads. Sau khi liên kết, Google cần tới 48 giờ để đổ số liệu sang GA4.');
            }

            return 'Liên kết GA4 ↔ Google Ads đang chạy. 30 ngày qua: '.$r['campaigns'].' chiến dịch, chi phí '
                .number_format($r['cost'], 0, ',', '.').' '.($r['currency'] ?? '').', '.number_format($r['clicks'], 0, ',', '.').' lượt click.';
        }

        $rows = $this->ads->search($s->external_id, $s->meta['login_customer_id'] ?? null,
            'SELECT customer.currency_code, metrics.cost_micros, metrics.clicks FROM customer WHERE segments.date DURING LAST_7_DAYS');
        $cost = array_sum(array_map(fn ($r) => (float) ($r['metrics']['costMicros'] ?? 0), $rows)) / 1_000_000;
        $clicks = array_sum(array_map(fn ($r) => (float) ($r['metrics']['clicks'] ?? 0), $rows));
        $currency = $rows[0]['customer']['currencyCode'] ?? ($s->meta['currency'] ?? '');

        return 'Google Ads phản hồi. 7 ngày qua: chi phí '.number_format($cost, 0, ',', '.')." {$currency}, ".number_format($clicks, 0, ',', '.').' lượt click.';
    }

    private function testFacebook(DataSource $s): string
    {
        $page = $this->meta->get("/{$s->external_id}", ['fields' => 'id,name,followers_count', 'access_token' => $s->page_token]);
        $this->meta->get("/{$s->external_id}/insights", ['metric' => 'page_media_view', 'period' => 'day', 'access_token' => $s->page_token]);

        return 'Page "'.($page['name'] ?? $s->external_id).'" phản hồi, đọc được Insights.';
    }

    private function testInstagram(DataSource $s): string
    {
        $ig = $this->meta->get("/{$s->external_id}", ['fields' => 'id,username,followers_count', 'access_token' => $s->page_token]);

        return '@'.($ig['username'] ?? '').' phản hồi. Người theo dõi: '.number_format((float) ($ig['followers_count'] ?? 0), 0, ',', '.');
    }

    private function save(DataSource $source, SourceStatus $status, string $message): array
    {
        $source->update([
            'status' => $status,
            'last_checked_at' => now(),
            'last_error' => $status === SourceStatus::Connected ? null : $message,
        ]);

        return ['ok' => $status === SourceStatus::Connected, 'status' => $status->value, 'label' => $status->label(), 'message' => $message];
    }
}
