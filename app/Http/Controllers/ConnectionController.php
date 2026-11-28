<?php

namespace App\Http\Controllers;

use App\Enums\Provider;
use App\Enums\SourceStatus;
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

    public function destroy(Company $company, string $provider)
    {
        $connection = $company->connections()->where('provider', $provider)->firstOrFail();
        $connection->dataSources()->update(['status' => SourceStatus::NeedsAuth, 'page_token' => null]);
        $connection->delete();

        return back()->with('status', 'Đã ngắt kết nối. Dữ liệu đã lưu vẫn được giữ.');
    }
}
