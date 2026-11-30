<?php

namespace App\Http\Controllers;

use App\Enums\SourceStatus;
use App\Integrations\IntegrationException;
use App\Integrations\Meta\MetaApi;
use App\Integrations\Meta\MetaCredentials;
use App\Models\Company;
use App\Models\Connection;
use Illuminate\Http\Request;

/**
 * Token Meta riêng cho một công ty, dùng khi Page của khách không gán được cho System User chung:
 *  - System User token của Business Manager khác, hoặc
 *  - token cá nhân của người được khách thêm vào Page (khi không liên lạc được quản trị viên doanh nghiệp sở hữu Page).
 * Token cá nhân ngắn hạn được tự đổi sang dài hạn (nếu có App ID/Secret); Page token lấy từ token dài hạn không hết hạn.
 */
class ConnectionController extends Controller
{
    public function __construct(private MetaApi $meta, private MetaCredentials $credentials) {}

    public function storeToken(Request $request, Company $company)
    {
        $data = $request->validate(['token' => ['required', 'string', 'min:20', 'max:1000']]);
        $token = trim($data['token']);

        try {
            $me = $this->meta->get('/me', ['fields' => 'id,name', 'access_token' => $token]);
        } catch (IntegrationException $e) {
            return back()->withErrors(['connection' => 'Token không dùng được: '.$e->getMessage()]);
        }

        // Xem loại token, hạn dùng và quyền; lỗi ở bước này không chặn việc lưu (một số token không tự xem được)
        $info = null;
        try {
            $info = $this->credentials->inspect($token);
        } catch (IntegrationException) {
        }

        $notes = [];
        if ($info) {
            if ($missing = array_diff(MetaCredentials::REQUIRED_SCOPES, $info['scopes'])) {
                return back()->withErrors(['connection' => 'Token thiếu quyền: '.implode(', ', $missing).'. Tạo lại token và tích đủ các quyền này.']);
            }
            if (array_diff(MetaCredentials::INSTAGRAM_SCOPES, $info['scopes'])) {
                $notes[] = 'Token không có quyền Instagram nên sẽ không lấy được số liệu Instagram.';
            }

            // Token cá nhân ngắn hạn (hết hạn trong vài giờ) → đổi sang dài hạn, nếu không Page token cũng chết theo
            if ($info['type'] === 'USER' && $info['expires_at'] && $info['expires_at']->lt(now()->addDays(2))) {
                if (! $this->credentials->hasApp()) {
                    return back()->withErrors(['connection' => 'Đây là token ngắn hạn, sẽ hết hạn lúc '.$info['expires_at']->setTimezone(config('app.timezone'))->format('H:i d/m')
                        .'. Hãy gia hạn ở Access Token Debugger của Meta rồi dán token mới, hoặc nhập App ID / App Secret ở Quản trị → Cài đặt để hệ thống tự gia hạn.']);
                }
                try {
                    $token = $this->credentials->exchangeLongLived($token);
                    $info = $this->credentials->inspect($token);
                    $notes[] = 'Đã tự đổi sang token dài hạn.';
                } catch (IntegrationException $e) {
                    return back()->withErrors(['connection' => 'Không đổi được sang token dài hạn: '.$e->getMessage()]);
                }
            }
        }

        Connection::updateOrCreate(
            ['company_id' => $company->id, 'provider' => 'facebook'],
            [
                'account_name' => $me['name'] ?? 'Token riêng',
                'account_id' => $me['id'] ?? null,
                'access_token' => $token,
                'expires_at' => $info['expires_at'] ?? null,
                'scopes' => $info ? ['type' => $info['type'], 'scopes' => $info['scopes']] : null,
                'created_by' => $request->user()->id,
            ]
        );

        return redirect()->route('sources.index')->with('status', trim('Đã lưu token Meta riêng cho công ty này. Hãy chọn Page. '.implode(' ', $notes)));
    }

    public function destroy(Company $company)
    {
        $connection = $company->connections()->where('provider', 'facebook')->firstOrFail();
        // Page token phụ thuộc token gốc → phải chọn lại Page bằng token chung
        $connection->dataSources()->update(['connection_id' => null, 'status' => SourceStatus::NeedsAuth, 'page_token' => null]);
        $connection->delete();

        return back()->with('status', 'Đã bỏ token Meta riêng. Hãy chọn lại Page. Dữ liệu đã lưu vẫn được giữ.');
    }
}
