<?php

namespace App\Models;

use App\Enums\Provider;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'website', 'logo_path', 'brand_keywords', 'is_active'];

    protected function casts(): array
    {
        return [
            'brand_keywords' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function connections(): HasMany
    {
        return $this->hasMany(Connection::class);
    }

    public function dataSources(): HasMany
    {
        return $this->hasMany(DataSource::class);
    }

    public function dashboard(): HasOne
    {
        return $this->hasOne(Dashboard::class);
    }

    public function annotations(): HasMany
    {
        return $this->hasMany(Annotation::class);
    }

    public function source(Provider $provider): ?DataSource
    {
        return $this->dataSources->firstWhere('provider', $provider);
    }

    public function connection(string $provider): ?Connection
    {
        return $this->connections->firstWhere('provider', $provider);
    }

    public function getOrCreateDashboard(): Dashboard
    {
        return $this->dashboard ?? tap($this->dashboard()->create(), fn (Dashboard $d) => $d->seedDefaultWidgets());
    }
}
