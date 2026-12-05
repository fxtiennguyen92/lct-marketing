<?php

namespace App\Modules\Progress\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ProgressTask extends Model
{
    protected $guarded = [];

    public const STATUSES = ['not_started' => 'Chưa bắt đầu', 'in_progress' => 'Đang thực hiện', 'done' => 'Hoàn thành'];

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

    /** Hoàn thành chậm: xong sau deadline, hoặc đã quá deadline mà chưa xong. */
    public function scopeEndLate(Builder $q, string $today): Builder
    {
        return $q->where(fn ($w) => $w->where('end_delay_days', '>', 0)
            ->orWhere(fn ($x) => $x->where('status', '!=', 'done')->whereNotNull('plan_end')->where('plan_end', '<', $today)));
    }

    public function source()
    {
        return $this->belongsTo(ProgressSource::class, 'source_id');
    }

    public function isStartLate(string $today): bool
    {
        return ($this->start_delay_days ?? 0) > 0 || (! $this->actual_start && $this->status === 'not_started' && $this->plan_start && $this->plan_start->toDateString() < $today);
    }

    public function isEndLate(string $today): bool
    {
        return ($this->end_delay_days ?? 0) > 0 || ($this->status !== 'done' && $this->plan_end && $this->plan_end->toDateString() < $today);
    }
}
