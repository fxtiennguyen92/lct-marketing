<?php

namespace App\Integrations\Sync;

use App\Models\DataSource;
use Carbon\CarbonImmutable;

interface Syncer
{
    /**
     * Lấy dữ liệu từ API và ghi vào DB.
     *
     * @param  list<string>  $warnings  lỗi không nghiêm trọng (một metric bị từ chối...)
     * @return int số dòng đã ghi
     */
    public function sync(DataSource $source, CarbonImmutable $from, CarbonImmutable $to, MetricWriter $writer, array &$warnings): int;

    /** Ngày mới nhất có thể có dữ liệu (GSC trễ vài ngày). */
    public function latestAvailableDate(): CarbonImmutable;
}
