<?php

namespace App\Http\Controllers;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use App\Integrations\ConnectionTester;
use App\Integrations\Google\GoogleOAuth;
use App\Integrations\IntegrationException;
use App\Integrations\Meta\MetaApi;
use App\Models\Company;
use App\Models\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Đăng nhập OAuth với Google (GA4 + GSC) hoặc Meta (Facebook + Instagram) cho công ty đang chọn.
 */
class ConnectionController extends Controller
{
    public function __construct(private GoogleOAuth $google, private MetaApi $meta) {}

    public function redirect(Request $request, Company $company, string $provider)
    {
        abort_unless(in_array($provider, ['google', 'facebook'], true), 404);

        $configured = $provider === 'google'
            ? config('services.google.client_id') && config('services.google.client_secret')
            : config('services.facebook.app_id') && config('services.facebook.app_secret');
        if (! $configured) {
            return redirect()->route('sources.index')->withErrors(['connection' => 'Chưa cấu hình '.($provider === 'google' ? 'GOOGLE_CLIENT_ID/SECRET' : 'FACEBOOK_APP_ID/SECRET').' trong file .env.']);
        }

        $state = Str::random(40);
        $request->session()->put("oauth_state.{$state}", ['company_id' => $company->id, 'provider' => $provider]);

        return redirect()->away($provider === 'google'
            ? $this->google->authorizationUrl($state)
            : $this->meta->authorizationUrl($state));
    }

    public function callback(Request $request, string $provider)
    {
        $state = $request->session()->pull('oauth_state.'.$request->query('state'));
        abort_unless($state && $state['provider'] === $provider, 403, 'Phiên kết nối không hợp lệ hoặc đã hết hạn. Hãy thử lại.');

        $company = Company::findOrFail($state['company_id']);
        abort_unless($request->user()->canAccessCompany($company), 403);
        $request->user()->forceFill(['current_company_id' => $company->id])->save();

        if ($request->filled('error')) {
            return redirect()->route('sources.index')->withErrors(['connection' => 'Bạn đã huỷ hoặc từ chối cấp quyền.']);
        }

        try {
            if ($provider === 'google') {
                $tokens = $this->google->exchangeCode($request->query('code'));
                $existing = $company->connections()->where('provider', 'google')->first();
                $connection = Connection::updateOrCreate(
                    ['company_id' => $company->id, 'provider' => 'google'],
                    [
                        'account_name' => $tokens['email'] ?? null,
                        'access_token' => $tokens['access_token'],
                        // Google chỉ trả refresh_token ở lần cấp quyền đầu → giữ token cũ nếu không có
                        'refresh_token' => $tokens['refresh_token'] ?? $existing?->refresh_token,
                        'expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
                        'scopes' => explode(' ', $tokens['scope'] ?? ''),
                        'created_by' => $request->user()->id,
                    ]
                );
                $providers = [Provider::Ga4, Provider::Gsc];
            } else {
                $tokens = $this->meta->exchangeCode($request->query('code'));
                $connection = Connection::updateOrCreate(
                    ['company_id' => $company->id, 'provider' => 'facebook'],
                    [
                        'account_name' => $tokens['name'],
                        'account_id' => $tokens['id'],
                        'access_token' => $tokens['access_token'],
                        'expires_at' => $tokens['expires_in'] ? now()->addSeconds((int) $tokens['expires_in']) : null,
                        'created_by' => $request->user()->id,
                    ]
                );
                $providers = [Provider::Facebook, Provider::Instagram];
            }
        } catch (IntegrationException $e) {
            return redirect()->route('sources.index')->withErrors(['connection' => $e->getMessage()]);
        }

        foreach ($providers as $p) {
            $source = $company->dataSources()->firstOrNew(['provider' => $p]);
            $source->connection_id = $connection->id;
            if ($source->status === null || $source->status === SourceStatus::NeedsAuth) {
                $source->status = $source->external_id ? SourceStatus::Connected : SourceStatus::Pending;
            }
            $source->save();
        }

        return redirect()->route('sources.index')->with('status', 'Đã đăng nhập '.($provider === 'google' ? 'Google' : 'Meta').'. Hãy chọn tài khoản cho từng nguồn.');
    }

    /**
     * Dán token Meta riêng cho công ty (System User token của Business Manager khác,
     * hoặc token người dùng dài hạn). Dùng khi Page không nằm trong Business Manager chung.
     */
    public function storeToken(Request $request, Company $company)
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:20', 'max:1000']]);
        $token = trim($data['token']);

        try {
            $me = $this->meta->get('/me', ['fields' => 'id,name', 'access_token' => $token]);
        } catch (IntegrationException $e) {
            return back()->withErrors(['connection' => 'Token không dùng được: '.$e->getMessage()]);
        }

        Connection::updateOrCreate(
            ['company_id' => $company->id, 'provider' => 'facebook'],
            [
                'account_name' => ($me['name'] ?? 'Token dán tay').' (token riêng)',
                'account_id' => $me['id'] ?? null,
                'access_token' => $token,
                'refresh_token' => null,
                'expires_at' => null,
                'created_by' => $request->user()->id,
            ]
        );

        return redirect()->route('sources.index')->with('status', 'Đã lưu token Meta riêng cho công ty này. Hãy chọn Page.');
    }

    public function destroy(Company $company, string $provider)
    {
        $connection = $company->connections()->where('provider', $provider)->firstOrFail();

        if ($provider === 'google') {
            // Quay về dùng Service Account chung; property/site đã chọn giữ nguyên, kiểm tra lại cho chắc
            $connection->dataSources()->update(['connection_id' => null]);
            $connection->delete();
            $company->load('dataSources');
            foreach ($company->dataSources->whereIn('provider', [Provider::Ga4, Provider::Gsc])->whereNotNull('external_id') as $source) {
                app(ConnectionTester::class)->test($source);
            }

            return back()->with('status', 'Đã bỏ kết nối Google riêng. Công ty dùng lại Service Account chung, hãy kiểm tra quyền nếu nguồn báo lỗi.');
        }

        // Token Page phụ thuộc token người dùng → phải chọn lại Page với token chung
        $connection->dataSources()->update(['connection_id' => null, 'status' => SourceStatus::NeedsAuth, 'page_token' => null]);
        $connection->delete();

        return back()->with('status', 'Đã bỏ kết nối Meta riêng. Hãy chọn lại Page. Dữ liệu đã lưu vẫn được giữ.');
    }
}
