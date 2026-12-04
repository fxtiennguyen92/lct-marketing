<?php

namespace App\Modules\Radar\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiCall extends Model
{
    protected $table = 'radar_ai_calls';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['called_at' => 'datetime', 'batch' => 'boolean', 'cost_usd' => 'float'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }
}
