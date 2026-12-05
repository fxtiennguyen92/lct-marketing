<?php

namespace App\Modules\Radar\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Profile extends Model
{
    protected $table = 'radar_profiles';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['forbidden_topics' => 'array', 'channels' => 'array'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    /** Mô tả ngắn gọn dùng trong prompt và để so mức tương đồng. */
    public function describe(): array
    {
        return array_filter([
            'industry' => $this->industry?->name,
            'niche' => $this->niche,
            'products' => $this->products,
            'usp' => $this->usp,
            'audience' => $this->audience,
            'region' => $this->region,
            'brand_voice' => $this->brand_voice,
            'production_capacity' => $this->production_capacity,
            'forbidden_topics' => $this->forbidden_topics ?: null,
            'channels' => $this->channels ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }
}
