<?php

namespace App\Modules\Radar\Console;

use App\Modules\Radar\Support\Health;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/** Gửi mail khi quá lâu không nhận được lần chạy thành công nào từ radar (máy tắt, mất mạng…). */
class CheckStale extends Command
{
    protected $signature = 'radar:check-stale';

    protected $description = 'Cảnh báo khi radar ngừng gửi dữ liệu';

    public function handle(): int
    {
        $health = Health::status();
        $to = config('radar.alert_email');

        if (! $health['stale']) {
            Cache::forget('radar:stale-alerted');
            $this->info('Radar hoạt động bình thường.');

            return self::SUCCESS;
        }

        $this->warn($health['message']);
        // Mỗi lần mất tín hiệu chỉ gửi một mail, tới khi radar chạy lại
        if ($to && ! Cache::has('radar:stale-alerted')) {
            Mail::raw($health['message']."\n\nKiểm tra máy chạy radar (bật máy, mạng, lệnh `radar daemon`).", function ($m) use ($to) {
                $m->to($to)->subject('[Radar] Không nhận được dữ liệu từ radar');
            });
            Cache::put('radar:stale-alerted', true, now()->addDays(7));
        }

        return self::SUCCESS;
    }
}
