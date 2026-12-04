<?php

namespace App\Modules\Radar\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trend extends Model
{
    protected $table = 'radar_trends';

    protected $guarded = [];

    public const STAGES = [
        'emerging' => ['label' => 'Mới lên', 'tone' => 'accent'],
        'rising' => ['label' => 'Đang lên', 'tone' => 'success'],
        'peak' => ['label' => 'Gần đỉnh', 'tone' => 'warning'],
        'stable' => ['label' => 'Ổn định', 'tone' => ''],
        'declining' => ['label' => 'Đang giảm', 'tone' => 'danger'],
    ];

    protected function casts(): array
    {
        return [
            'sources' => 'array',
            'meta' => 'array',
            'is_hidden' => 'boolean',
            'is_pinned' => 'boolean',
            'post_before' => 'date',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    public function points(): HasMany
    {
        return $this->hasMany(TrendPoint::class)->orderBy('date');
    }

    public function rawItems(): BelongsToMany
    {
        return $this->belongsToMany(RawItem::class, 'radar_trend_items', 'trend_id', 'raw_item_id');
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage]['label'] ?? ($this->stage ?: '—');
    }

    public function stageTone(): string
    {
        return self::STAGES[$this->stage]['tone'] ?? '';
    }
}
