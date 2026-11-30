<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Integrations\Google\GoogleApi;
use App\Integrations\Google\ServiceAccount;
use App\Integrations\IntegrationException;
use App\Integrations\Meta\MetaApi;
use App\Integrations\Meta\MetaCredentials;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Cài đặt kết nối dùng chung cho mọi khách hàng:
 *  - Service Account Google (GA4 + Search Console)
 *  - System User token Meta (Facebook Page + Instagram)
 */
class SettingsController extends Controller
{
    public function __construct(
        private ServiceAccount $serviceAccount,
        private MetaCredentials $metaCredentials,
        private GoogleApi $google,
        private MetaApi $meta,
    ) {}

    public function edit()
    {
        return view('admin.settings', [
            'serviceAccountEmail' => $this->serviceAccount->email(),
            'serviceAccountProject' => $this->serviceAccount->credentials()['project_id'] ?? null,
            'hasSystemToken' => (bool) $this->metaCredentials->systemToken(),
            'metaAppId' => $this->metaCredentials->appId(),
            'hasMetaApp' => $this->metaCredentials->hasApp(),
        ]);
    }

    public function updateGoogle(Request $request)
    {
        $request->validate([
            'json' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'max:20', 'mimetypes:application/json,text/plain'],
        ]);
        $json = $request->file('file')?->get() ?? trim((string) $request->input('json'));
        if ($json === '') {
            return back()->withErrors(['google' => 'Dán nội dung hoặc chọn file JSON của Service Account.']);
        }
        if ($error = ServiceAccount::validateJson($json)) {
            return back()->withErrors(['google' => $error]);
        }

        Setting::put(ServiceAccount::SETTING, $json, $request->user()->id);
        Cache::flush(); // danh sách property/site và token cũ không còn đúng

        return back()->with('status', 'Đã lưu Service Account '.$this->serviceAccount->email().'. Bấm "Kiểm tra" để xác nhận.');
    }

    public function updateMeta(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:20', 'max:1000']]);
        $token = trim($data['token']);

        try {
            $me = $this->meta->get('/me', ['fields' => 'id,name', 'access_token' => $token]);
        } catch (IntegrationException $e) {
            return back()->withErrors(['meta' => 'Token không dùng được: '.$e->getMessage()]);
        }

        Setting::put(MetaCredentials::SETTING, $token, $request->user()->id);
        Cache::flush();

        return back()->with('status', 'Đã lưu token Meta của "'.($me['name'] ?? $me['id'] ?? '').'".');
    }

    /**
     * App ID + App Secret của app Meta (tuỳ chọn): dùng để tự đổi token cá nhân ngắn hạn sang dài hạn
     * khi nhập token riêng cho công ty.
     */
    public function updateMetaApp(Request $request)
    {
        $data = $request->validate([
            'app_id' => ['required', 'regex:/^\d{5,20}$/'],
            'app_secret' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/i'],
        ], [
            'app_id.regex' => 'App ID là dãy số (xem ở developers.facebook.com → app → Cài đặt → Cơ bản).',
            'app_secret.regex' => 'App Secret gồm 32 ký tự chữ và số.',
        ]);

        try {
            $app = $this->meta->get('/'.$data['app_id'], ['fields' => 'id,name', 'access_token' => $data['app_id'].'|'.$data['app_secret']]);
        } catch (IntegrationException $e) {
            return back()->withErrors(['meta_app' => 'App ID / App Secret không đúng: '.$e->getMessage()]);
        }

        Setting::put(MetaCredentials::APP_ID, $data['app_id'], $request->user()->id);
        Setting::put(MetaCredentials::APP_SECRET, $data['app_secret'], $request->user()->id);

        return back()->with('status', 'Đã lưu app Meta "'.($app['name'] ?? $data['app_id']).'".');
    }

    public function destroy(Request $request, string $key)
    {
        abort_unless(in_array($key, ['google', 'meta', 'meta-app'], true), 404);
        if ($key === 'meta-app') {
            Setting::put(MetaCredentials::APP_ID, null);
            Setting::put(MetaCredentials::APP_SECRET, null);

            return back()->with('status', 'Đã xoá App ID / App Secret.');
        }
        Setting::put($key === 'google' ? ServiceAccount::SETTING : MetaCredentials::SETTING, null);
        Cache::flush();

        return back()->with('status', 'Đã xoá cấu hình.');
    }

    /** Gọi thử API bằng thông tin chung, trả về số tài khoản truy cập được. */
    public function test(string $key)
    {
        // Gọi tối đa 3 API, mỗi cái tự hết hạn sau 20 giây → nới giới hạn 30 giây mặc định của PHP
        @set_time_limit(120);

        try {
            if ($key === 'google') {
                $properties = $this->google->ga4Properties();
                $sites = $this->google->gscSites();

                return response()->json(['ok' => true, 'message' => sprintf(
                    'Kết nối được. Service account đang xem được %d property GA4 và %d site Search Console.',
                    count($properties), count($sites)
                )]);
            }

            $token = $this->metaCredentials->systemToken();
            abort_unless($token, 422, 'Chưa có token.');
            $pages = iterator_to_array($this->meta->paginate('/me/accounts', ['fields' => 'id,name,instagram_business_account', 'limit' => 100, 'access_token' => $token]), false);
            $ig = count(array_filter($pages, fn ($p) => ! empty($p['instagram_business_account'])));

            return response()->json(['ok' => true, 'message' => sprintf(
                'Kết nối được. Token đang quản lý %d Page, trong đó %d Page có Instagram Business liên kết.', count($pages), $ig
            )]);
        } catch (IntegrationException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }
    }
}
