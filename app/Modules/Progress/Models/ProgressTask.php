<?php

namespace App\Modules\Progress\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProgressTask extends Model
{
    protected $guarded = [];

    public const STATUSES = ['not_started' => 'Chưa thực hiện', 'in_progress' => 'Đang thực hiện', 'done' => 'Hoàn tất'];

    /** Hai trạng thái trễ, tính thêm bên cạnh trạng thái chính (một task có thể vừa Hoàn tất vừa Hoàn thành chậm). */
    public const LATE = ['start_late' => 'Bắt đầu chậm', 'end_late' => 'Hoàn thành chậm'];

    protected function casts(): array
    {
        return [
            'plan_start' => 'date', 'plan_end' => 'date', 'actual_start' => 'date', 'actual_end' => 'date',
            'plan_kpi' => 'float', 'actual_kpi' => 'float', 'completion_percent' => 'float',
            'warnings' => 'array', 'imported_at' => 'datetime',
        ];
    }

    /** Bắt đầu chậm: bắt đầu sau ngày dự kiến, hoặc đã quá ngày dự kiến mà chưa bắt đầu. */
    public function scopeStartLate(Builder $q, string $today): Builder
    {
        return $q->where(fn ($w) => $w->where('start_delay_days', '>', 0)
            ->orWhere(fn ($x) => $x->whereNull('actual_start')->where('status', 'not_started')->whereNotNull('plan_start')->where('plan_start', '<', $today)));
    }

    /**
     * Hoàn thành chậm: xong sau ngày hoàn thành dự kiến, hoặc đang thực hiện mà đã quá ngày đó.
     * Task chưa thực hiện chỉ tính "Bắt đầu chậm", không xét ngày hoàn thành.
     */
    public function scopeEndLate(Builder $q, string $today): Builder
    {
        return $q->where(fn ($w) => $w->where('end_delay_days', '>', 0)
            ->orWhere(fn ($x) => $x->where('status', 'in_progress')->whereNotNull('plan_end')->where('plan_end', '<', $today)));
    }

    public function source()
    {
        return $this->belongsTo(ProgressSource::class, 'source_id');
    }

    /**
     * Nhãn trễ để hiện cạnh trạng thái, vd [['Hoàn thành trễ 2 ngày', 'danger']].
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public function lateBadges(string $today): array
    {
        $out = [];
        $days = fn ($d) => (int) $d->diffInDays(CarbonImmutable::parse($today), true);
        if (($this->start_delay_days ?? 0) > 0) {
            $out[] = ["Bắt đầu trễ {$this->start_delay_days} ngày", 'warning'];
        } elseif (! $this->actual_start && $this->status === 'not_started' && $this->plan_start && $this->plan_start->toDateString() < $today) {
            $out[] = ['Quá ngày bắt đầu '.$days($this->plan_start).' ngày', 'warning'];
        }
        if (($this->end_delay_days ?? 0) > 0) {
            $out[] = ["Hoàn thành trễ {$this->end_delay_days} ngày", 'danger'];
        } elseif ($this->status === 'in_progress' && $this->plan_end && $this->plan_end->toDateString() < $today) {
            $out[] = ['Quá ngày hoàn thành '.$days($this->plan_end).' ngày', 'danger'];
        }

        return $out;
    }

    public function isStartLate(string $today): bool
    {
        return ($this->start_delay_days ?? 0) > 0 || (! $this->actual_start && $this->status === 'not_started' && $this->plan_start && $this->plan_start->toDateString() < $today);
    }

    public function isEndLate(string $today): bool
    {
        return ($this->end_delay_days ?? 0) > 0 || ($this->status === 'in_progress' && $this->plan_end && $this->plan_end->toDateString() < $today);
    }
}
