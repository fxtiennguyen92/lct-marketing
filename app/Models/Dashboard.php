<?php

namespace App\Models;

use App\Enums\Provider;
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

    /**
     * Thêm cụm widget của một nguồn vào cuối dashboard (bỏ qua widget đã có).
     * Gọi khi nguồn vừa được kết nối lần đầu, để dashboard đang dùng có ngay biểu đồ của nguồn mới.
     */
    public function appendProviderWidgets(Provider $provider): int
    {
        $existing = $this->widgets()->pluck('type')->all();
        $bottom = (int) $this->widgets()->selectRaw('MAX(y + h) as bottom')->value('bottom');
        $added = 0;
        foreach (WidgetRegistry::providerLayout($provider) as $item) {
            if (! in_array($item['type'], $existing, true)) {
                $this->widgets()->create(['y' => $bottom + $item['y']] + $item);
                $added++;
            }
        }

        return $added;
    }
}
