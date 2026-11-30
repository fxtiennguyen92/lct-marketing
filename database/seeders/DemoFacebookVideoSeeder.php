<?php

namespace Database\Seeders;

use App\Enums\Provider;
use App\Models\Company;
use App\Models\DataSource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Bổ sung số liệu mẫu cho "Công ty Demo" (không xoá hay sửa dữ liệu đang có):
 *   - Video: lượt xem ≥ 3 giây, ≥ 1 phút, tổng thời gian xem
 *   - Lượt xem tách theo người đã theo dõi / chưa theo dõi
 * Dựa trên lượt xem page_media_view đã có của từng ngày. Chạy lại an toàn (ghi đè đúng các chỉ số này).
 *
 *   php artisan db:seed --class=DemoFacebookVideoSeeder --force
 */
class DemoFacebookVideoSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::where('name', 'Công ty Demo')->first();
        $fb = $company ? DataSource::where('company_id', $company->id)->where('provider', Provider::Facebook)->first() : null;
        if (! $fb) {
            $this->command?->warn('Không tìm thấy nguồn Facebook của Công ty Demo, bỏ qua.');

            return;
        }

        mt_srand(2026);
        $views = DB::table('metrics_daily')
            ->where('data_source_id', $fb->id)->where('metric', 'page_media_view')->where('dimension', '')
            ->orderBy('date')->get(['date', 'value', 'is_final']);

        $rows = [];
        $push = function (string $date, string $metric, float $value, bool $final, string $dim = '', string $dv = '') use (&$rows, $fb) {
            $rows[] = [
                'data_source_id' => $fb->id, 'date' => $date, 'metric' => $metric, 'dimension' => $dim,
                'dimension_value' => $dv, 'dimension_hash' => $dim === '' ? '' : md5($dv),
                'value' => round($value, 4), 'is_final' => $final, 'fetched_at' => now(),
            ];
        };
        $noise = fn ($a = 0.15) => 1 + (mt_rand(-1000, 1000) / 1000) * $a;

        foreach ($views as $i => $r) {
            $date = substr((string) $r->date, 0, 10);
            $v = (float) $r->value;
            $final = (bool) $r->is_final;

            // Video chiếm ~22% lượt xem; ~9% số lượt xem 3 giây kéo dài ≥ 1 phút; TB 14–22 giây mỗi lượt
            $v3 = round($v * 0.22 * $noise(0.2));
            $push($date, 'page_video_views', $v3, $final);
            $push($date, 'fb_video_views_60s', round($v3 * 0.09 * $noise(0.3)), $final);
            $push($date, 'page_video_view_time', $v3 * (18 * $noise(0.22)) * 1000, $final);

            // Người chưa theo dõi tăng dần (nội dung tiếp cận người mới nhiều hơn), dao động theo ngày
            $nonFollower = min(0.8, max(0.35, 0.5 + $i / 3000 + (mt_rand(-1000, 1000) / 1000) * 0.06));
            $other = round($v * $nonFollower);
            $push($date, 'page_media_view', $v - $other, $final, 'is_from_followers', '1');
            $push($date, 'page_media_view', $other, $final, 'is_from_followers', '0');
        }

        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('metrics_daily')->upsert($chunk,
                ['data_source_id', 'date', 'metric', 'dimension', 'dimension_hash'],
                ['dimension_value', 'value', 'is_final', 'fetched_at']);
        }

        $this->command?->info('Đã bổ sung '.count($rows).' dòng số liệu video và người theo dõi cho Công ty Demo.');
    }
}
