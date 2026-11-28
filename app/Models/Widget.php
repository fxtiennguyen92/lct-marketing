<?php

namespace App\Models;

use App\Widgets\WidgetRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Widget extends Model
{
    protected $fillable = ['dashboard_id', 'type', 'x', 'y', 'w', 'h', 'settings'];

    protected function casts(): array
    {
        return ['settings' => 'array'];
    }

    public function dashboard(): BelongsTo
    {
        return $this->belongsTo(Dashboard::class);
    }

    public function definition(): ?array
    {
        return WidgetRegistry::get($this->type);
    }
}
