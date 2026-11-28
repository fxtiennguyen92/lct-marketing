<?php

namespace App\Http\Controllers;

use App\Enums\SourceStatus;
use App\Integrations\IntegrationException;
use App\Integrations\Meta\MetaApi;
use App\Models\Company;
use App\Models\Connection;
use Illuminate\Http\Request;

/**
 * Token Meta riêng cho một công ty — chỉ dùng khi Page của khách nằm ở Business Manager
 * khác, không gán được cho System User chung (Quản trị → Cài đặt).
 */
class ConnectionController extends Controller
{
    public function __construct(private MetaApi $meta) {}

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
                'account_name' => $me['name'] ?? 'Token riêng',
                'account_id' => $me['id'] ?? null,
                'access_token' => $token,
                'created_by' => $request->user()->id,
            ]
        );

        return redirect()->route('sources.index')->with('status', 'Đã lưu token Meta riêng cho công ty này. Hãy chọn Page.');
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
