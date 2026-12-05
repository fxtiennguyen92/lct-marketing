<?php

namespace Tests\Feature\Progress;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;

/**
 * Dựng dữ liệu giả của Google Sheets API (2 lần batchGet: giá trị gốc và giá trị hiển thị).
 * Mỗi ô khai báo [giá trị gốc, giá trị hiển thị] hoặc chỉ một giá trị (dùng cho cả hai).
 */
class FakeSheet
{
    public const ID = '1AbCdEfGhIjKlMnOpQrStUvWxYz0123456789abcd';

    public static function date(string $ymd): array
    {
        $d = CarbonImmutable::parse($ymd);

        return [(int) CarbonImmutable::create(1899, 12, 30)->diffInDays($d), $d->format('d/m/Y')];
    }

    /** Mẫu mới: tiêu đề 2 dòng, dòng nhóm giữa file, tiêu đề lặp lại, ô Kênh gộp dọc. */
    public static function newTemplate(): array
    {
        $d = fn ($x) => self::date($x);

        return [
            ['KẾ HOẠCH MARKETING THÁNG 12'],
            [],
            ['STT', 'Kênh', 'Công việc', 'Ưu tiên', 'Dự kiến', '', '', 'Thực tế', '', '', '% KPIs'],
            ['', '', '', '', 'Start', 'Deadline', 'KPIs', 'Start', 'Deadline', 'KPIs', ''],
            ['I. CHIẾN DỊCH NOEL'],
            [1, 'Facebook', 'Đăng 10 bài Noel', 'Cao', $d('2026-12-01'), $d('2026-12-10'), 10, $d('2026-12-03'), $d('2026-12-12'), 8, [0.8, '80%']],
            [2, '', 'Chạy quảng cáo Noel', 'Trung bình', $d('2026-12-05'), $d('2026-12-20'), [1000, '1.000'], $d('2026-12-05'), '', [500, '500'], ''],
            ['STT', 'Kênh', 'Công việc', 'Ưu tiên', 'Dự kiến', '', '', 'Thực tế', '', '', '% KPIs'],
            ['', '', '', '', 'Start', 'Deadline', 'KPIs', 'Start', 'Deadline', 'KPIs', ''],
            ['II. TẾT', '', 'Chuẩn bị Tết'],
            [3, 'TikTok', 'Video Tết', 'Cao', '01/11/2026', '05/11', '4 video', '', '', '', ''],
            [4, 'Website', 'Bài SEO', 'Thấp', $d('2027-01-02'), $d('2027-01-30'), 5, 'chưa rõ', '', '', ''],
            [],
        ];
    }

    /** Mẫu hiện tại: thêm Nhóm việc, Nghiệp vụ; Ngày bắt đầu / Ngày hoàn thành / Hoàn thành KPIs. */
    public static function currentTemplate(): array
    {
        $d = fn ($x) => self::date($x);

        return [
            ['STT', 'Kênh', 'Nhóm việc', 'Nghiệp vụ', 'Công việc', 'Ưu tiên', 'Dự kiến', '', '', 'Thực tế', '', '', '% KPIs'],
            ['', '', '', '', '', '', 'Ngày bắt đầu', 'Ngày hoàn thành', 'KPIs', 'Ngày bắt đầu', 'Ngày hoàn thành', 'Hoàn thành KPIs', ''],
            [1, 'Facebook', 'Content', 'Sáng tạo nội dung', 'Viết 8 bài', 'Cao', $d('2026-12-01'), $d('2026-12-08'), 8, $d('2026-12-01'), $d('2026-12-09'), 8, ''],
            [2, '', '', '', 'Thiết kế 8 ảnh', 'Cao', $d('2026-12-02'), $d('2026-12-10'), 8, $d('2026-12-04'), '', 5, ''],
            [3, 'Facebook', 'Quảng cáo', 'Chạy ads', 'Chạy ads Noel', 'Trung bình', $d('2026-12-05'), $d('2026-12-20'), 100, '', '', '', ''],
            [4, 'Website', 'Content', 'SEO', 'Bài SEO Tết', 'Thấp', $d('2026-11-20'), $d('2026-11-30'), 4, '', '', '', ''],
        ];
    }

    /** Mẫu cũ: STT ở B2, chỉ một bộ Start / Deadline / KPIs (thực tế). */
    public static function oldTemplate(): array
    {
        $d = fn ($x) => self::date($x);

        return [
            [],
            ['', 'STT', 'Kênh', 'Công việc', 'Ưu tiên', 'Start', 'Deadline', 'KPIs', '% KPIs'],
            ['', 1, 'Zalo', 'Gửi tin OA', 'Cao', $d('2026-10-01'), $d('2026-10-05'), 3, [1, '100%']],
        ];
    }

    /**
     * @param  array<string, array>  $sheets  tiêu đề → các dòng (file mặc định self::ID)
     * @param  array<string, array{title: string, sheets: array}>  $more  thêm file khác: id → nội dung
     */
    public static function fake(array $sheets, string $title = 'Tiến độ marketing', array $more = []): void
    {
        $files = [self::ID => ['title' => $title, 'sheets' => $sheets]] + $more;
        $split = function (array $rows, bool $formatted) {
            return array_map(fn ($row) => array_map(function ($c) use ($formatted) {
                if (is_array($c)) {
                    return $formatted ? $c[1] : $c[0];
                }

                return $formatted ? (string) $c : $c;
            }, $row), $rows);
        };

        Http::fake(function ($request) use ($files, $split) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'tok', 'expires_in' => 3600]);
            }
            if (! preg_match('#/spreadsheets/([^/?:]+)#', $url, $m) || ! isset($files[$m[1]])) {
                return Http::response(['error' => ['message' => 'Requested entity was not found.']], 404);
            }
            $file = $files[$m[1]];
            if (str_contains($url, ':batchGet')) {
                $query = (string) parse_url($url, PHP_URL_QUERY);
                parse_str($query, $q);
                preg_match_all('/ranges=([^&]+)/', $query, $mm);
                $formatted = ($q['valueRenderOption'] ?? '') === 'FORMATTED_VALUE';
                $ranges = [];
                foreach ($mm[1] as $r) {
                    $range = rawurldecode($r);
                    $t = str_replace("''", "'", substr($range, 1, strrpos($range, "'!") - 1));
                    $ranges[] = ['range' => $range, 'values' => $split($file['sheets'][$t] ?? [], $formatted)];
                }

                return Http::response(['valueRanges' => $ranges]);
            }
            $i = 0;

            return Http::response(['properties' => ['title' => $file['title']], 'sheets' => array_map(fn ($t) => [
                'properties' => ['sheetId' => 100 + $i++, 'title' => $t, 'gridProperties' => ['rowCount' => 1000, 'columnCount' => 26]],
            ], array_merge(array_keys($file['sheets']), ['Tổng hợp', 'Timelines nháp', 'Timeline']))]);
        });
    }
}
