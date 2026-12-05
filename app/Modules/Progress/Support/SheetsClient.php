<?php

namespace App\Modules\Progress\Support;

use App\Integrations\Google\ServiceAccount;
use App\Integrations\HttpClient;
use App\Integrations\IntegrationException;
use Illuminate\Http\Client\Response;

/**
 * Đọc Google Sheet bằng Google Sheets API, dùng Service Account chung của hệ thống
 * (Quản trị → Cài đặt). File cần được chia sẻ cho email của Service Account, hoặc để
 * "Bất kỳ ai có đường liên kết đều xem được".
 */
class SheetsClient
{
    private const API = 'https://sheets.googleapis.com/v4/spreadsheets/';

    public function __construct(private ServiceAccount $serviceAccount) {}

    /** Lấy ID file từ link chia sẻ (hoặc chính ID). */
    public static function spreadsheetId(string $urlOrId): ?string
    {
        $s = trim($urlOrId);
        if (preg_match('#/spreadsheets/d/([a-zA-Z0-9_-]{20,})#', $s, $m)) {
            return $m[1];
        }

        return preg_match('/^[a-zA-Z0-9_-]{25,}$/', $s) ? $s : null;
    }

    /** @return array{title: string, sheets: array<int, array{gid: int, title: string, rows: int, cols: int}>} */
    public function meta(string $id): array
    {
        $json = $this->get($id, 'fields=properties.title,sheets.properties(sheetId,title,index,gridProperties(rowCount,columnCount))')->json();

        return [
            'title' => $json['properties']['title'] ?? $id,
            'sheets' => collect($json['sheets'] ?? [])->map(fn ($s) => [
                'gid' => (int) ($s['properties']['sheetId'] ?? 0),
                'title' => (string) ($s['properties']['title'] ?? ''),
                'rows' => (int) ($s['properties']['gridProperties']['rowCount'] ?? 0),
                'cols' => (int) ($s['properties']['gridProperties']['columnCount'] ?? 0),
            ])->all(),
        ];
    }

    /**
     * Toàn bộ ô của các sheet: [tiêu đề sheet => [[['v' => giá trị gốc, 'f' => giá trị hiển thị], …], …]]
     *
     * @param  array<int, string>  $titles
     * @return array<string, array<int, array<int, array{v: mixed, f: string}>>>
     */
    public function values(string $id, array $titles, string $range = 'A1:AZ3000'): array
    {
        if (! $titles) {
            return [];
        }
        $ranges = collect($titles)->map(fn ($t) => 'ranges='.rawurlencode("'".str_replace("'", "''", $t)."'!{$range}"))->implode('&');
        $raw = $this->get($id.'/values:batchGet', $ranges.'&majorDimension=ROWS&valueRenderOption=UNFORMATTED_VALUE&dateTimeRenderOption=SERIAL_NUMBER')->json('valueRanges', []);
        $fmt = $this->get($id.'/values:batchGet', $ranges.'&majorDimension=ROWS&valueRenderOption=FORMATTED_VALUE')->json('valueRanges', []);

        $out = [];
        foreach (array_values($titles) as $i => $title) {
            $vRows = $raw[$i]['values'] ?? [];
            $fRows = $fmt[$i]['values'] ?? [];
            $rows = [];
            $n = max(count($vRows), count($fRows));
            for ($r = 0; $r < $n; $r++) {
                $vr = $vRows[$r] ?? [];
                $fr = $fRows[$r] ?? [];
                $cells = [];
                for ($c = 0, $m = max(count($vr), count($fr)); $c < $m; $c++) {
                    $cells[] = ['v' => $vr[$c] ?? '', 'f' => (string) ($fr[$c] ?? '')];
                }
                $rows[] = $cells;
            }
            $out[$title] = $rows;
        }

        return $out;
    }

    private function get(string $path, string $query): Response
    {
        $token = $this->serviceAccount->accessToken();
        $res = HttpClient::send(fn ($http) => $http->withToken($token)->timeout(60)->get(self::API.$path.'?'.$query), 'Google Sheets');
        if ($res->successful()) {
            return $res;
        }
        $message = (string) $res->json('error.message', $res->body());
        $email = $this->serviceAccount->email();

        throw match (true) {
            str_contains($message, 'has not been used') || str_contains($message, 'is disabled') => new IntegrationException(
                'Google Sheets API chưa được bật trong Google Cloud project của Service Account. Vào Google Cloud Console → APIs & Services → Library → Google Sheets API → Enable, đợi vài phút rồi thử lại.'),
            $res->status() === 403 => IntegrationException::permission(
                "Chưa có quyền đọc file. Chia sẻ file cho {$email} (quyền Người xem), hoặc đặt chia sẻ \"Bất kỳ ai có đường liên kết\"."),
            $res->status() === 404 => new IntegrationException('Không tìm thấy file. Kiểm tra lại link Google Sheet.'),
            $res->status() === 400 && str_contains($message, 'not supported') => new IntegrationException(
                'Đây là file Excel tải lên Drive, chưa phải Google Sheet. Mở file → Tệp → Lưu dưới dạng Google Trang tính, rồi dùng link của bản mới.'),
            default => new IntegrationException("Google Sheets lỗi {$res->status()}: {$message}"),
        };
    }
}
