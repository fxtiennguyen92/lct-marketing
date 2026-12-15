<?php

namespace App\Modules\MktPlan\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiCall extends Model
{
    protected $table = 'mkt_ai_calls';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['cost_usd' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function spentSince(\DateTimeInterface $from): float
    {
        return (float) self::where('created_at', '>=', $from)->sum('cost_usd');
    }
}
