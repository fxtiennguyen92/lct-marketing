<?php

namespace App\Modules\MktPlan\Models;

use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Brief marketing của một công ty: kênh, doanh nghiệp, định hướng nội dung; kèm 1–3 persona. */
class Brief extends Model
{
    protected $table = 'mkt_briefs';

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['channels' => 'array', 'capacity' => 'array', 'voice' => 'array', 'pillars' => 'array'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function personas(): HasMany
    {
        return $this->hasMany(Persona::class)->orderByDesc('is_primary')->orderBy('sort')->orderBy('id');
    }

    public static function forCompany(Company $company): self
    {
        return self::firstOrNew(['company_id' => $company->id], [
            'business_type' => 'b2c',
            'website_url' => $company->website,
        ]);
    }

    public function hasChannel(string $channel): bool
    {
        return in_array($channel, $this->channels ?? [], true);
    }
}
