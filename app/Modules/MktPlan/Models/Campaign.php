<?php

namespace App\Modules\MktPlan\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Chiến dịch trong kế hoạch: Hero (lớn, theo mùa) / Hub (định kỳ) / Help (giải đáp, SEO). */
class Campaign extends Model
{
    public const TYPES = [
        'hero' => ['label' => 'Hero', 'hint' => 'Chiến dịch lớn theo mùa, sự kiện, ra mắt'],
        'hub' => ['label' => 'Hub', 'hint' => 'Nội dung định kỳ giữ tương tác'],
        'help' => ['label' => 'Help', 'hint' => 'Giải đáp câu hỏi khách hay tìm, chủ yếu blog'],
    ];

    public const FUNNELS = [
        'tofu' => ['label' => 'Nhận biết', 'short' => 'TOFU'],
        'mofu' => ['label' => 'Cân nhắc', 'short' => 'MOFU'],
        'bofu' => ['label' => 'Chuyển đổi', 'short' => 'BOFU'],
    ];

    public const REVIEW = [
        'pending' => ['label' => 'Chờ duyệt', 'badge' => ''],
        'approved' => ['label' => 'Đã duyệt', 'badge' => 'badge-success'],
        'changes' => ['label' => 'Cần sửa', 'badge' => 'badge-warning'],
    ];

    protected $table = 'mkt_campaigns';

    protected $guarded = ['id', 'plan_id'];

    protected function casts(): array
    {
        return ['channels' => 'array', 'kpis' => 'array', 'start_date' => 'immutable_date', 'end_date' => 'immutable_date'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function activeIn(\DateTimeInterface $from, \DateTimeInterface $to): bool
    {
        return $this->start_date <= $to && $this->end_date >= $from;
    }
}
