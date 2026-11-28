<?php

namespace App\Models;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DataSource extends Model
{
    protected $fillable = [
        'company_id', 'connection_id', 'provider', 'external_id', 'name', 'page_token',
        'status', 'last_error', 'last_checked_at', 'last_synced_at', 'meta',
    ];

    protected $hidden = ['page_token'];

    protected function casts(): array
    {
        return [
            'provider' => Provider::class,
            'status' => SourceStatus::class,
            'page_token' => 'encrypted',
            'last_checked_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(MetricDaily::class);
    }

    public function syncRuns(): HasMany
    {
        return $this->hasMany(SyncRun::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(SocialPost::class);
    }

    public function isReady(): bool
    {
        return $this->status === SourceStatus::Connected && $this->external_id;
    }
}
