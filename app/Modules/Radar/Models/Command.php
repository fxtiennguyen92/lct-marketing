<?php

namespace App\Modules\Radar\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Command extends Model
{
    protected $table = 'radar_commands';

    protected $guarded = [];

    public const TYPES = [
        'run_all' => 'Chạy toàn bộ (thu thập + xử lý + AI)',
        'collect' => 'Chỉ thu thập (một nguồn hoặc tất cả)',
        'pipeline' => 'Chỉ xử lý + chấm điểm + ý tưởng',
        'plans' => 'Lập kế hoạch tháng',
    ];

    protected function casts(): array
    {
        return ['params' => 'array', 'result' => 'array', 'claimed_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
