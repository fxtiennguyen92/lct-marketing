<?php

namespace App\Modules\SeoCheck\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nhật ký mỗi lần gọi Gemini: prompt, kết quả, token, số truy vấn tìm kiếm, chi phí. */
class SeoCheckAiCall extends Model
{
    protected $fillable = ['seo_check_id', 'user_id', 'purpose', 'model', 'prompt', 'response', 'input_tokens', 'output_tokens', 'search_queries', 'cost_usd', 'duration_ms', 'status', 'error'];

    protected function casts(): array
    {
        return ['cost_usd' => 'float'];
    }

    public function check(): BelongsTo
    {
        return $this->belongsTo(SeoCheck::class, 'seo_check_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function spentSince(\DateTimeInterface $from): float
    {
        return (float) static::where('created_at', '>=', $from)->sum('cost_usd');
    }
}
