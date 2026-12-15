<?php

namespace App\Modules\MktPlan\Models;

use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kế hoạch marketing dài hạn (1–12 tháng) của một công ty. */
class Plan extends Model
{
    public const MODES = ['direction' => 'Định hướng', 'kpi' => 'Có KPI'];

    public const BUDGET_MODES = ['estimate' => 'Ước tính', 'fixed' => 'Cố định'];

    public const STATUSES = [
        'draft' => ['label' => 'Nháp', 'badge' => ''],
        'sent' => ['label' => 'Đã gửi khách', 'badge' => 'badge-accent'],
        'changes' => ['label' => 'Khách yêu cầu sửa', 'badge' => 'badge-warning'],
        'approved' => ['label' => 'Đã duyệt', 'badge' => 'badge-success'],
    ];

    /** Các phần của kế hoạch theo khung SOSTAC. */
    public const SECTIONS = [
        'situation' => ['label' => 'Tình hình', 'hint' => 'Doanh nghiệp, khách hàng mục tiêu, hiện trạng từng kênh.'],
        'objectives' => ['label' => 'Mục tiêu', 'hint' => 'Kết quả muốn đạt trong thời gian kế hoạch.'],
        'strategy' => ['label' => 'Chiến lược', 'hint' => 'Định vị, thông điệp chính, vai trò từng kênh, trụ cột nội dung.'],
        'tactics' => ['label' => 'Chiến thuật', 'hint' => 'Chiến dịch theo giai đoạn, nhịp đăng từng kênh.'],
        'actions' => ['label' => 'Hành động', 'hint' => 'Lịch nội dung từng tháng, ai làm gì.'],
        'control' => ['label' => 'Kiểm soát', 'hint' => 'Chỉ số theo dõi, tần suất xem lại và điều chỉnh.'],
    ];

    protected $table = 'mkt_plans';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_month' => 'immutable_date', 'brief_snapshot' => 'array', 'sections' => 'array', 'kpis' => 'array',
            'channel_roles' => 'array', 'generation' => 'array', 'sent_at' => 'datetime', 'approved_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class)->orderBy('start_date')->orderBy('sort')->orderBy('id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class)->orderBy('publish_at')->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class)->orderBy('created_at');
    }

    public function endMonth(): CarbonImmutable
    {
        return $this->start_month->addMonths($this->months - 1);
    }

    /** Danh sách tháng của kế hoạch (ngày 1 mỗi tháng). @return list<CarbonImmutable> */
    public function monthList(): array
    {
        return array_map(fn ($i) => $this->start_month->addMonths($i), range(0, $this->months - 1));
    }

    /**
     * Các giai đoạn: từ 6 tháng trở lên chia theo quý (3 tháng/giai đoạn), ngắn hơn chia theo tháng.
     *
     * @return list<array{key: string, label: string, from: CarbonImmutable, to: CarbonImmutable}>
     */
    public function periods(): array
    {
        $size = $this->months >= 6 ? 3 : 1;
        $out = [];
        for ($i = 0; $i < $this->months; $i += $size) {
            $from = $this->start_month->addMonths($i);
            $to = $this->start_month->addMonths(min($i + $size, $this->months) - 1)->endOfMonth();
            $n = intdiv($i, $size) + 1;
            $out[] = [
                'key' => ($size === 3 ? 'G' : 'T').$n,
                'label' => ($size === 3 ? "Giai đoạn {$n}" : "Tháng {$n}").' ('.$from->format('m/Y').($size === 3 ? ' – '.$to->format('m/Y') : '').')',
                'from' => $from,
                'to' => $to,
            ];
        }

        return $out;
    }

    public function isEditable(): bool
    {
        return $this->status !== 'approved';
    }

    public function visibleToClient(): bool
    {
        return $this->status !== 'draft';
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status]['label'] ?? $this->status;
    }

    public function periodLabel(): string
    {
        return $this->start_month->format('m/Y').' – '.$this->endMonth()->format('m/Y').' ('.$this->months.' tháng)';
    }
}
