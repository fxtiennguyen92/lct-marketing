<?php

namespace App\Modules\Radar\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Industry extends Model
{
    protected $table = 'radar_industries';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'seasonal_events' => 'array',
            'banned_terms' => 'array',
            'content_formats' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function sources(): HasMany
    {
        return $this->hasMany(Source::class);
    }

    public function profiles(): HasMany
    {
        return $this->hasMany(Profile::class);
    }
}
