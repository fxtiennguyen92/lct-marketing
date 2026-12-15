<?php

namespace App\Modules\MktPlan\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Một bài trong lịch nội dung, kèm bản nháp hiện tại (các bản cũ ở PostVersion). */
class Post extends Model
{
    public const CHANNELS = [
        'facebook' => ['label' => 'Facebook', 'icon' => 'ti-brand-facebook'],
        'linkedin' => ['label' => 'LinkedIn', 'icon' => 'ti-brand-linkedin'],
        'blog' => ['label' => 'Blog', 'icon' => 'ti-article'],
    ];

    public const FORMATS = [
        'image' => ['label' => 'Ảnh đơn', 'rate' => ['facebook' => 'fb_image', 'linkedin' => 'li_post']],
        'carousel' => ['label' => 'Carousel', 'rate' => ['facebook' => 'fb_carousel', 'linkedin' => 'li_post']],
        'video' => ['label' => 'Video ngắn', 'rate' => ['facebook' => 'fb_video', 'linkedin' => 'fb_video']],
        'text' => ['label' => 'Chữ / tài liệu', 'rate' => ['facebook' => 'fb_image', 'linkedin' => 'li_post']],
        'article' => ['label' => 'Bài blog', 'rate' => ['blog' => 'blog_post']],
    ];

    /** Loại bài theo tỷ lệ nội dung: Facebook 70/20/10, LinkedIn 4-1-1. */
    public const MIX = [
        'value' => 'Giá trị',
        'share' => 'Chia sẻ, tuyển chọn',
        'reshare' => 'Chia sẻ lại',
        'sell' => 'Bán hàng',
    ];

    public const FRAMEWORKS = ['aida' => 'AIDA', 'pas' => 'PAS'];

    protected $table = 'mkt_posts';

    protected $guarded = ['id', 'plan_id'];

    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'publish_at' => 'immutable_datetime', 'blog_meta' => 'array'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(PostVersion::class)->orderByDesc('id');
    }

    public function rateCode(): ?string
    {
        return self::FORMATS[$this->format]['rate'][$this->channel] ?? null;
    }

    public function hasDraft(): bool
    {
        return filled($this->body);
    }
}
