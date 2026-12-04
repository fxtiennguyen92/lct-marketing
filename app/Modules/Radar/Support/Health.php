<?php

namespace App\Modules\Radar\Support;

use App\Modules\Radar\Models\Run;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class Health
{
    /** @return array{stale: bool, last_success: ?CarbonInterface, last_run: ?Run, message: string} */
    public static function status(): array
    {
        $lastRun = Run::latest('started_at')->first();
        $lastSuccess = Run::whereIn('status', ['success', 'partial'])->max('finished_at');
        $lastSuccess = $lastSuccess ? Carbon::parse($lastSuccess) : null;
        $hours = (int) config('radar.stale_after_hours', 30);

        if (! $lastRun) {
            return ['stale' => false, 'last_success' => null, 'last_run' => null, 'message' => 'Radar chưa gửi lần chạy nào.'];
        }

        $stale = ! $lastSuccess || $lastSuccess->lt(now()->subHours($hours));

        return [
            'stale' => $stale,
            'last_success' => $lastSuccess,
            'last_run' => $lastRun,
            'message' => $stale
                ? 'Đã hơn '.$hours.' giờ không nhận được lần chạy thành công nào từ radar'.($lastSuccess ? ' (lần cuối: '.$lastSuccess->format('d/m/Y H:i').').' : '.')
                : 'Lần chạy thành công gần nhất: '.$lastSuccess->format('d/m/Y H:i').'.',
        ];
    }
}
