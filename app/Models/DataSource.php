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

    /** Nguồn dữ liệu mẫu (Công ty Demo): không gọi API thật, không đồng bộ, không kiểm tra kết nối. */
    public function isDemo(): bool
    {
        return str_starts_with((string) $this->external_id, 'demo-');
    }

    /** Bỏ nguồn dữ liệu mẫu khỏi các lượt đồng bộ. */
    public function scopeSyncable($query)
    {
        return $query->whereNotNull('external_id')->where('external_id', 'not like', 'demo-%');
    }

    public function isReady(): bool
    {
        return $this->status === SourceStatus::Connected && $this->external_id;
    }
}
