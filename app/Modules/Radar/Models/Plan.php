<?php

namespace App\Modules\Radar\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    protected $table = 'radar_plans';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['month' => 'date', 'pillars' => 'array', 'items' => 'array'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function ideas(): HasMany
    {
        return $this->hasMany(Idea::class);
    }
}
