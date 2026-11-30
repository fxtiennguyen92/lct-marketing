<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Artisan;

/**
 * "Cron qua web" cho hosting không có cron chạy lệnh (IONOS Web Hosting chỉ có cron dạng HTTP, 1 lần/ngày).
 * Một dịch vụ cron ngoài (vd cron-job.org) gọi GET /cron/{CRON_TOKEN} mỗi 5 phút:
 *   1. schedule:run  → tới giờ thì xếp việc đồng bộ vào hàng chờ
 *   2. queue:work    → xử lý hàng chờ trong ~25 giây rồi trả kết quả
 * Việc đang chạy dở khi hết giờ vẫn tiếp tục (ignore_user_abort) cho tới khi xong.
 */
class CronController extends Controller
{
    public function __invoke(string $token): JsonResponse
    {
        $expected = (string) config('integrations.cron_token');
        abort_if($expected === '' || ! hash_equals($expected, $token), 404);

        ignore_user_abort(true);
        @set_time_limit(0);

        Artisan::call('schedule:run');
        $schedule = trim(Artisan::output());

        Artisan::call('queue:work', [
            '--stop-when-empty' => true,
            '--max-time' => 25,
            '--tries' => 2,
        ]);
        $queue = trim(Artisan::output());

        return response()->json([
            'ok' => true,
            'schedule' => $schedule,
            'queue' => $queue,
        ]);
    }
}
