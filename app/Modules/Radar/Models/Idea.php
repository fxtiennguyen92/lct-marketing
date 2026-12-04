<?php

namespace App\Modules\Radar\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Idea extends Model
{
    protected $table = 'radar_ideas';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['hashtags' => 'array', 'post_before' => 'date'];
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
