<?php

namespace App\Modules\Radar\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nguồn 3 tầng: hệ thống (không gắn gì), ngành (industry_id), công ty (company_id). */
class Source extends Model
{
    protected $table = 'radar_sources';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    public function scopeLabel(): string
    {
        return $this->company_id ? 'Công ty' : ($this->industry_id ? 'Ngành' : 'Hệ thống');
    }
}
