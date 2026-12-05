<?php

namespace App\Http\Controllers;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use App\Integrations\ConnectionTester;
use App\Integrations\Google\GoogleAdsApi;
use App\Integrations\Google\GoogleApi;
use App\Integrations\Google\ServiceAccount;
use App\Integrations\IntegrationException;
use App\Integrations\Meta\MetaApi;
use App\Integrations\Meta\MetaCredentials;
use App\Jobs\SyncDataSource;
use App\Models\Company;
use App\Models\DataSource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DataSourceController extends Controller
{
    public function __construct(
        private GoogleApi $google,
        private MetaApi $meta,
        private ConnectionTester $tester,
        private ServiceAccount $serviceAccount,
        private MetaCredentials $metaCredentials,
        private GoogleAdsApi $ads,
    ) {}

    public function index(Request $request, Company $company)
    {
        // Lấy danh sách property/site/Page từ Google và Meta có thể mất vài chục giây lần đầu
        @set_time_limit(120);

        $facebook = $company->connection('facebook');

        $options = [];
        $errors = [];
        foreach (Provider::cases() as $p) {
            try {
                $options[$p->value] = $this->options($company, $p, $request->boolean('refresh'));
            } catch (IntegrationException $e) {
                $options[$p->value] = [];
                $errors[$p->value] = $e->getMessage();
            }
        }
        if ($this->adsApiError) {
            $errors['google_ads'] = 'Chưa đọc trực tiếp qua Google Ads API được ('.$this->adsApiError.'). Vẫn dùng được cách "Qua GA4".';
        }

        return view('sources.index', [
            'company' => $company,
            'connections' => ['google' => null, 'google_ads' => null, 'facebook' => $facebook],
            'serviceAccountEmail' => $this->serviceAccount->email(),
            'hasSystemToken' => (bool) $this->metaCredentials->systemToken(),
            'sources' => collect(Provider::cases())->mapWithKeys(fn ($p) => [$p->value => $company->source($p)]),
            'options' => $options,
            'optionErrors' => $errors,
            'runs' => $company->dataSources->mapWithKeys(fn ($s) => [$s->provider->value => $s->syncRuns()->latest('started_at')->limit(5)->get()]),
        ]);
    }

    /** Chọn property / site / Page cho nguồn dữ liệu. */
    public function update(Request $request, Company $company, string $provider)
    {
        @set_time_limit(120);

        $provider = Provider::from($provider);
        abort_if($provider === Provider::Instagram, 422, 'Instagram được nhận tự động từ Facebook Page.');
        $request->validate(['external_id' => ['required', 'string', 'max:255']]);

        $option = collect($this->options($company, $provider))->firstWhere('id', $request->external_id);
        if (! $option) {
            return back()->withErrors(['connection' => 'Tài khoản đã chọn không còn khả dụng.']);
        }

        $source = $company->dataSources()->firstOrNew(['provider' => $provider]);
        $changed = $source->external_id !== $option['id'];
        if ($changed && $source->exists) {
            // Đổi sang tài khoản khác → xoá dữ liệu cũ để không trộn lẫn
            $source->metrics()->delete();
            $source->posts()->delete();
            DB::table('gsc_queries_daily')->where('data_source_id', $source->id)->delete();
        }
        $source->fill([
            'connection_id' => $provider === Provider::Facebook ? $company->connection('facebook')?->id : null,
            'external_id' => $option['id'],
            'name' => $option['name'],
            'page_token' => $option['token'] ?? null,
            'status' => SourceStatus::Pending,
            // Google Ads: mã MCC phải gửi kèm khi đọc tài khoản con, và đơn vị tiền của tài khoản
            // (đọc qua GA4 thì đơn vị tiền lấy từ property GA4 ở lần đồng bộ đầu)
            'meta' => $provider === Provider::GoogleAds
                ? array_filter(['login_customer_id' => $option['login'] ?? null, 'currency' => $option['currency'] ?? null])
                : $source->meta,
        ])->save();

        if ($provider === Provider::Facebook) {
            $this->linkInstagram($company, $option);
        }

        $result = $this->tester->test($source);
        $added = 0;
        if ($result['ok']) {
            $this->queueSync($source->fresh());
            // Nguồn mới (chưa có widget trên dashboard): thêm sẵn các biểu đồ của nguồn này
            $added = $company->getOrCreateDashboard()->appendProviderWidgets($provider);
        }

        return back()->with('status', $result['ok']
            ? "Đã chọn {$option['name']}. Đang lấy dữ liệu ".config('integrations.backfill_days').' ngày gần nhất ở chế độ nền.'
                .($added ? " Đã thêm {$added} biểu đồ {$provider->label()} vào cuối dashboard." : '')
            : "Đã chọn {$option['name']} nhưng kiểm tra thất bại: {$result['message']}");
    }

    public function test(Company $company, string $provider)
    {
        $source = $company->source(Provider::from($provider));
        if (! $source) {
            return response()->json(['ok' => false, 'status' => 'missing', 'label' => 'Chưa kết nối', 'message' => 'Chưa kết nối nguồn này.']);
        }

        return response()->json($this->tester->test($source));
    }

    public function sync(Company $company, string $provider)
    {
        $source = $company->source(Provider::from($provider));
        abort_unless($source?->external_id, 404);
        $this->queueSync($source);

        return back()->with('status', 'Đã xếp lịch đồng bộ '.$source->provider->label().'. Dữ liệu sẽ cập nhật sau ít phút.');
    }

    public function destroy(Company $company, string $provider)
    {
        $company->source(Provider::from($provider))?->delete();

        return back()->with('status', 'Đã xoá nguồn dữ liệu và toàn bộ số liệu đã lưu của nguồn này.');
    }

    /**
     * Đưa việc đồng bộ vào hàng đợi. Nếu chưa chạy queue worker (QUEUE_CONNECTION=sync, hay gặp ở máy local)
     * thì chạy sau khi trả trang về, để người dùng không phải chờ lấy dữ liệu 90 ngày.
     */
    private function queueSync(DataSource $source): void
    {
        if (config('queue.default') === 'sync' && ! app()->runningUnitTests()) {
            SyncDataSource::dispatchAfterResponse($source);
        } else {
            SyncDataSource::dispatch($source);
        }
    }

    /** Danh sách tài khoản có thể chọn cho từng nguồn (cache 10 phút). */
    private function options(Company $company, Provider $provider, bool $refresh = false): array
    {
        if ($provider === Provider::Instagram) {
            return [];
        }

        if ($provider === Provider::Facebook) {
            $own = $company->connection('facebook');
            $token = $this->metaCredentials->tokenFor($company);
            if (! $token) {
                return [];
            }
            // Token chung (System User) dùng chung cache cho mọi công ty
            $key = $own ? "options:{$company->id}:facebook:{$own->updated_at?->timestamp}" : 'options:system:facebook:'.md5($token);
            if ($refresh) {
                Cache::forget($key);
            }

            return Cache::remember($key, 600, fn () => collect($this->meta->pages($token))
                ->map(fn ($p) => [
                    'id' => $p['id'],
                    'name' => $p['name'],
                    'token' => $p['access_token'] ?? null,
                    'instagram' => $p['instagram_business_account'] ?? null,
                ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all());
        }

        // Google: Service Account chung, danh sách dùng chung cho mọi công ty
        if (! $this->serviceAccount->configured()) {
            return [];
        }

        // Google Ads: thêm lựa chọn đọc qua GA4 của công ty (khi Cloud project chưa được duyệt Google Ads API).
        // Lỗi của Google Ads API chỉ báo ra khi không có lựa chọn GA4 nào.
        if ($provider === Provider::GoogleAds) {
            $ga4 = $company->source(Provider::Ga4);
            $via = $ga4?->external_id && ! $ga4->isDemo()
                ? [['id' => 'ga4:'.$ga4->external_id, 'name' => 'Qua GA4: '.($ga4->name ?: $ga4->external_id).' (GA4 đã liên kết Google Ads)']]
                : [];
            try {
                $api = $this->googleOptions($provider, $refresh);
            } catch (IntegrationException $e) {
                if (! $via) {
                    throw $e;
                }
                $this->adsApiError = $e->getMessage();
                $api = [];
            }

            return [...$via, ...$api];
        }

        return $this->googleOptions($provider, $refresh);
    }

    /** Lỗi khi đọc danh sách tài khoản qua Google Ads API (vẫn chọn được cách qua GA4). */
    private ?string $adsApiError = null;

    private function googleOptions(Provider $provider, bool $refresh): array
    {
        $key = "options:sa:{$provider->value}:".md5((string) $this->serviceAccount->email());
        if ($refresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, 600, fn () => collect(match ($provider) {
            Provider::Ga4 => $this->google->ga4Properties(),
            Provider::GoogleAds => $this->ads->accounts(),
            default => $this->google->gscSites(),
        })->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all());
    }

    /**
     * Kiểm tra Page có tài khoản Instagram Business liên kết hay không.
     * Có → bật nguồn Instagram. Không → đánh dấu "không khả dụng" để widget hiện lý do.
     */
    private function linkInstagram(Company $company, array $page): void
    {
        $ig = $company->dataSources()->firstOrNew(['provider' => Provider::Instagram]);
        $ig->connection_id = $company->connection('facebook')?->id;

        if (! empty($page['instagram']['id'])) {
            if ($ig->external_id && $ig->external_id !== $page['instagram']['id'] && $ig->exists) {
                $ig->metrics()->delete();
                $ig->posts()->delete();
            }
            $ig->fill([
                'external_id' => $page['instagram']['id'],
                'name' => '@'.($page['instagram']['username'] ?? $page['instagram']['id']),
                'page_token' => $page['token'] ?? null,
                'status' => SourceStatus::Pending,
            ])->save();
            if ($this->tester->test($ig)['ok']) {
                $this->queueSync($ig->fresh());
            }
        } else {
            $ig->fill([
                'external_id' => null,
                'name' => null,
                'page_token' => null,
                'status' => SourceStatus::Unavailable,
                'last_error' => 'Page "'.$page['name'].'" chưa liên kết tài khoản Instagram Business/Creator.',
            ])->save();
        }
    }
}
