<?php

namespace App\Models;

use App\Widgets\WidgetRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Dashboard extends Model
{
    protected $fillable = ['company_id', 'name'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function widgets(): HasMany
    {
        return $this->hasMany(Widget::class)->orderBy('y')->orderBy('x');
    }

    /** Bố cục mặc định cho công ty mới. */
    public function seedDefaultWidgets(): void
    {
        foreach (WidgetRegistry::defaultLayout() as $item) {
            $this->widgets()->create($item);
        }
    }
}
