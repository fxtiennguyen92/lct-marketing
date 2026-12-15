<?php

namespace App\Modules\MktPlan\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Link brief gửi khách tự điền (không cần đăng nhập, có hạn dùng). */
class BriefInvite extends Model
{
    public const QUESTIONS = [
        'customers' => ['label' => 'Khách hàng thật của bạn là ai?', 'hint' => 'Độ tuổi, nghề nghiệp, khu vực, họ mua để làm gì. Nếu bán cho doanh nghiệp: ngành, quy mô, ai là người quyết định mua.', 'merge' => 'products'],
        'why_us' => ['label' => 'Vì sao khách chọn bạn mà không chọn nơi khác?', 'hint' => 'Những lời khách hay khen, điều chỉ bạn có.', 'merge' => 'usp'],
        'pains' => ['label' => 'Khách thường gặp vấn đề gì trước khi tìm đến bạn?', 'hint' => null, 'merge' => 'usp'],
        'taboos' => ['label' => 'Điều gì không được nói hoặc không được hứa?', 'hint' => 'Chủ đề nhạy cảm, cam kết không đảm bảo được, đối thủ không nhắc tên.', 'merge' => 'donts'],
        'offers' => ['label' => 'Ưu đãi, sản phẩm mới sắp có?', 'hint' => null, 'merge' => 'offers'],
        'seasons' => ['label' => 'Mùa cao điểm, sự kiện quan trọng trong năm?', 'hint' => null, 'merge' => 'seasons'],
    ];

    protected $table = 'mkt_brief_invites';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'expires_at' => 'datetime', 'submitted_at' => 'datetime', 'merged_at' => 'datetime'];
    }

    public static function issue(Brief $brief, ?int $userId, int $days = 14): self
    {
        return self::create(['brief_id' => $brief->id, 'token' => Str::random(48), 'expires_at' => now()->addDays($days), 'created_by' => $userId]);
    }

    public function brief(): BelongsTo
    {
        return $this->belongsTo(Brief::class);
    }

    public function isOpen(): bool
    {
        return ! $this->submitted_at && $this->expires_at->isFuture();
    }

    public function getRouteKeyName(): string
    {
        return 'token';
    }
}
