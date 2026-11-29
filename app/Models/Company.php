<?php

namespace App\Models;

use App\Enums\Provider;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;

class Company extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'website', 'logo_path', 'brand_keywords', 'is_active'];

    protected function casts(): array
    {
        return [
            'brand_keywords' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function logoUrl(): ?string
    {
        // Phục vụ qua route (không cần symlink public/storage); ?v= để trình duyệt tải lại khi đổi logo
        return $this->logo_path ? route('companies.logo', ['company' => $this, 'v' => substr(md5($this->logo_path), 0, 8)]) : null;
    }

    public function deleteLogo(): void
    {
        if ($this->logo_path) {
            Storage::disk('public')->delete($this->logo_path);
        }
    }

    /** Chữ cái đầu dùng khi chưa có logo, ví dụ "Nhà hàng Sen" → "NS". */
    public function initials(): string
    {
        $words = preg_split('/\s+/u', trim($this->name)) ?: [];
        $letters = array_map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)), array_slice($words, 0, 2));

        return implode('', $letters) ?: '?';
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
