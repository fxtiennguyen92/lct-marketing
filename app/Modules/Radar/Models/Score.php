<?php

namespace App\Modules\Radar\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Score extends Model
{
    protected $table = 'radar_scores';

    protected $guarded = [];

    public const STATUSES = ['new' => 'Mới', 'used' => 'Đã dùng', 'skipped' => 'Bỏ qua', 'irrelevant' => 'Không liên quan'];

    protected function casts(): array
    {
        return ['rule_pass' => 'boolean', 'scored_at' => 'datetime', 'feedback_at' => 'datetime'];
    }

    public function trend(): BelongsTo
    {
        return $this->belongsTo(Trend::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
