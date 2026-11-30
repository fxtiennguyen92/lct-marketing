<?php

use App\Enums\SourceStatus;
use App\Integrations\Sync\SyncService;
use App\Jobs\SyncDataSource;
use App\Models\DataSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
| Đồng bộ dữ liệu: 2h sáng (bản chính) và mỗi 3 giờ trong ngày (cập nhật số liệu hôm nay).
| Nguồn ở trạng thái "error" vẫn được thử lại; "needs_auth" thì chờ người dùng kết nối lại.
*/
Schedule::call(function () {
    DataSource::query()
        ->whereIn('status', [SourceStatus::Connected, SourceStatus::Error])
        ->whereNotNull('external_id')
        ->each(fn (DataSource $s) => SyncDataSource::dispatch($s));
})->name('sync-all-sources')->cron('15 2,8,11,14,17,20 * * *')->withoutOverlapping();

// Chạy trong cùng tiến trình (không gọi tiến trình "php artisan" con) để cũng chạy được khi cron gọi qua web
Schedule::call(fn () => Artisan::call('queue:prune-failed', ['--hours' => 168]))->name('prune-failed-jobs')->daily();

/*
| Hosting chia sẻ (IONOS Web Hosting) không có Supervisor để giữ queue:work chạy liên tục.
| Cron gọi schedule:run mỗi 5 phút → mỗi lần chạy một worker tối đa ~4 phút rồi dừng.
| Khóa chống chạy chồng hết hạn sau 10 phút, để worker bị hosting dừng giữa chừng không chặn queue mãi.
*/
Schedule::command('queue:work --stop-when-empty --max-time=230 --tries=2 --timeout=1800')
    ->name('queue-worker')
    ->everyMinute()
    ->withoutOverlapping(10)
    // Khi cron gọi qua web (/cron/...) thì CronController tự chạy worker; tiến trình con ở đây sẽ dùng nhầm PHP CGI
    ->when(fn () => app()->runningInConsole());

Artisan::command('sources:sync {id? : ID nguồn dữ liệu, bỏ trống để đồng bộ tất cả} {--from=} {--to=}', function (SyncService $sync) {
    $query = DataSource::query()->whereNotNull('external_id');
    if ($this->argument('id')) {
        $query->whereKey($this->argument('id'));
    }
    $from = $this->option('from') ? CarbonImmutable::parse($this->option('from')) : null;
    $to = $this->option('to') ? CarbonImmutable::parse($this->option('to')) : null;

    $query->each(function (DataSource $source) use ($sync, $from, $to) {
        $this->info("→ {$source->company_id} / {$source->provider->label()} ({$source->name})");
        $run = $sync->run($source, $from, $to);
        $this->line("  {$run->status}: {$run->rows} dòng".($run->error ? "\n  ".$run->error : ''));
    });
})->purpose('Đồng bộ dữ liệu ngay (chạy trực tiếp, không qua queue)');
