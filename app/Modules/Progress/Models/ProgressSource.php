<?php

namespace App\Modules\Progress\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgressSource extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'auto_sync' => 'boolean',
            'last_checked_at' => 'datetime',
            'last_imported_at' => 'datetime',
            'last_import_summary' => 'array',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function sheets(): HasMany
    {
        return $this->hasMany(ProgressSheet::class, 'source_id')->orderBy('id');
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(ProgressMapping::class, 'source_id')->orderBy('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProgressTask::class, 'source_id');
    }
}
