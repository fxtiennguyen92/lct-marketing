<?php

namespace App\Modules\MktPlan\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Góp ý trên kế hoạch / chiến dịch / bài đăng. Khách chỉ bình luận; Quản lý sửa rồi đánh dấu đã xử lý. */
class Comment extends Model
{
    protected $table = 'mkt_comments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_client' => 'boolean', 'resolved_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('resolved_at');
    }
}
