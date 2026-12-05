<?php

namespace App\Modules\Radar\Console;

use App\Modules\Radar\Models\Command;
use App\Modules\Radar\Models\RawItem;
use Illuminate\Console\Command as ConsoleCommand;

/** Web chỉ giữ dữ liệu thô trong RADAR_RAW_RETENTION_DAYS ngày; kho đầy đủ nằm ở máy chạy radar. */
class PruneRawItems extends ConsoleCommand
{
    protected $signature = 'radar:prune';

    protected $description = 'Xoá dữ liệu thô Radar quá hạn lưu trên web';

    public function handle(): int
    {
        $days = max(7, (int) config('radar.raw_retention_days'));
        $deleted = 0;
        do {
            $n = RawItem::where('collected_date', '<', now()->subDays($days)->toDateString())->limit(1000)->delete();
            $deleted += $n;
        } while ($n > 0);

        // Lệnh đã nhận nhưng radar không báo xong sau 6 giờ → coi như lỗi
        Command::where('status', 'claimed')->where('claimed_at', '<', now()->subHours(6))
            ->update(['status' => 'failed', 'result' => json_encode(['error' => 'Radar không báo kết quả sau 6 giờ']), 'finished_at' => now()]);

        $this->info("Đã xoá {$deleted} bản ghi thô cũ hơn {$days} ngày.");

        return self::SUCCESS;
    }
}
