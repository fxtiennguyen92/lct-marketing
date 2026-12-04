<?php

namespace App\Modules\Radar\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Run extends Model
{
    protected $table = 'radar_runs';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'summary' => 'array'];
    }

    public function steps(): HasMany
    {
        return $this->hasMany(RunStep::class)->orderBy('id');
    }

    public function aiCalls(): HasMany
    {
        return $this->hasMany(AiCall::class);
    }

    public function tone(): string
    {
        return match ($this->status) {
            'success' => 'success',
            'partial' => 'warning',
            'failed' => 'danger',
            default => 'accent',
        };
    }
}
