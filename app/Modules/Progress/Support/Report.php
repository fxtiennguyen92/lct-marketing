<?php

namespace App\Modules\Progress\Support;

use App\Modules\Progress\Models\ProgressTask;
use Illuminate\Support\Collection;

/**
 * Báo cáo tiến độ: số task, % đang làm, % hoàn thành, bắt đầu chậm, hoàn thành chậm.
 * "Chậm" tính theo ngày hôm nay cho task chưa có ngày thực tế (đã quá hạn mà chưa bắt đầu / chưa xong).
 */
class Report
{
    /** @param  Collection<int, ProgressTask>  $tasks */
    public static function summarize(Collection $tasks, string $today): array
    {
        $total = $tasks->count();
        $count = fn (callable $fn) => $tasks->filter($fn)->count();
        $pct = fn (int $n) => $total ? round($n / $total * 100, 1) : 0;

        $notStarted = $count(fn ($t) => $t->status === 'not_started');
        $inProgress = $count(fn ($t) => $t->status === 'in_progress');
        $done = $count(fn ($t) => $t->status === 'done');
        $startLate = $count(fn ($t) => $t->isStartLate($today));
        $endLate = $count(fn ($t) => $t->isEndLate($today));
        $startDelays = $tasks->pluck('start_delay_days')->filter(fn ($d) => $d > 0);
        $endDelays = $tasks->pluck('end_delay_days')->filter(fn ($d) => $d > 0);
        $completion = $tasks->pluck('completion_percent')->filter(fn ($c) => $c !== null);

        return [
            'total' => $total,
            'not_started' => $notStarted, 'not_started_pct' => $pct($notStarted),
            'in_progress' => $inProgress, 'in_progress_pct' => $pct($inProgress),
            'done' => $done, 'done_pct' => $pct($done),
            'start_late' => $startLate, 'start_late_pct' => $pct($startLate),
            'end_late' => $endLate, 'end_late_pct' => $pct($endLate),
            'avg_start_delay' => $startDelays->isNotEmpty() ? round($startDelays->avg(), 1) : null,
            'avg_end_delay' => $endDelays->isNotEmpty() ? round($endDelays->avg(), 1) : null,
            'avg_completion' => $completion->isNotEmpty() ? round($completion->avg(), 1) : null,
        ];
    }

    public const EMPTY = ['channel' => '(Chưa ghi kênh)', 'business' => '(Chưa ghi nghiệp vụ)', 'work_group' => '(Chưa ghi nhóm việc)'];

    /**
     * Thống kê theo Kênh / Nghiệp vụ / Nhóm việc. Khoá là giá trị trong file, '' = ô trống.
     *
     * @param  Collection<int, ProgressTask>  $tasks
     * @return array<string, array>
     */
    public static function byField(Collection $tasks, string $field, string $today): array
    {
        return $tasks->groupBy(fn ($t) => (string) $t->{$field})
            ->map(fn ($g) => self::summarize($g, $today))
            ->sortByDesc('total')->all();
    }

    /**
     * Tỉ lệ số task theo một cột (vd nhóm việc), kèm % hoàn tất của từng nhóm.
     *
     * @param  Collection<int, ProgressTask>  $tasks
     * @return list<array{value: string, count: int, pct: float, done_pct: float}>
     */
    public static function shares(Collection $tasks, string $field): array
    {
        $total = $tasks->count();

        return $tasks->groupBy(fn ($t) => (string) $t->{$field})
            ->map(fn ($g, $value) => [
                'value' => (string) $value,
                'count' => $g->count(),
                'pct' => $total ? round($g->count() / $total * 100, 1) : 0,
                'done_pct' => round($g->where('status', 'done')->count() / max(1, $g->count()) * 100, 1),
            ])
            ->sortByDesc('count')->values()->all();
    }

    /** @param  Collection<int, ProgressTask>  $tasks */
    public static function bySheet(Collection $tasks, string $today): array
    {
        return $tasks->groupBy('sheet_title')->map(fn ($g) => self::summarize($g, $today))->all();
    }
}
