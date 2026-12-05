<?php

namespace App\Modules\Progress\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Integrations\IntegrationException;
use App\Models\Company;
use App\Modules\Progress\Models\ProgressSource;
use App\Modules\Progress\Models\ProgressTask;
use App\Modules\Progress\Support\Importer;
use App\Modules\Progress\Support\Report;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tiến độ thực hiện.
 *   index  báo cáo tổng thể + theo kênh, lọc theo khoảng ngày (mặc định 1 tháng) và kênh
 *   tasks  chi tiết từng task (mới nhất trước), lọc theo ngày, kênh, trạng thái
 *   refresh  đọc lại mọi file Google Sheet của công ty (chỉ các sheet đã lưu cách chọn cột)
 */
class ReportController extends Controller
{
    public const PRESETS = ['1m' => '1 tháng', '3m' => '3 tháng', '6m' => '6 tháng', '1y' => '1 năm', 'all' => 'Tất cả'];

    public function index(Request $request, Company $company)
    {
        $files = $this->files($request, $company);
        if ($files instanceof Response) {
            return $files;
        }
        $range = $this->range($request);
        $today = now()->toDateString();
        $tasks = $this->query($company, $range, $request->input('channel'))
            ->get(['id', 'channel', 'status', 'plan_start', 'plan_end', 'actual_start', 'actual_end', 'start_delay_days', 'end_delay_days', 'completion_percent']);

        return view('progress::report.index', [
            'company' => $company,
            'files' => $files,
            'range' => $range,
            'today' => $today,
            'summary' => Report::summarize($tasks, $today),
            'channels' => Report::byChannel($tasks, $today),
            'channelOptions' => $this->channelOptions($company),
            'filters' => $this->filters($request, $range),
        ]);
    }

    public function tasks(Request $request, Company $company)
    {
        $files = $this->files($request, $company);
        if ($files instanceof Response) {
            return $files;
        }
        $range = $this->range($request);
        $today = now()->toDateString();
        $status = $request->input('status');

        $list = $this->query($company, $range, $request->input('channel'))
            ->when(in_array($status, array_keys(ProgressTask::STATUSES), true), fn ($q) => $q->where('status', $status))
            ->when($status === 'start_late', fn ($q) => $q->startLate($today))
            ->when($status === 'end_late', fn ($q) => $q->endLate($today))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('task', 'like', "%{$s}%")->orWhere('group_name', 'like', "%{$s}%")))
            ->with('source:id,title')
            ->orderByRaw('COALESCE(plan_start, actual_start) DESC')->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return view('progress::report.tasks', [
            'company' => $company,
            'files' => $files,
            'range' => $range,
            'today' => $today,
            'list' => $list,
            'channelOptions' => $this->channelOptions($company),
            'filters' => $this->filters($request, $range) + ['status' => $status, 'q' => $request->input('q')],
        ]);
    }

    public function refresh(Company $company, Importer $importer)
    {
        @set_time_limit(300);
        $done = [];
        $errors = [];
        foreach (ProgressSource::where('company_id', $company->id)->get() as $source) {
            try {
                $s = $importer->import($source);
                $done[] = "\"{$source->title}\": {$s['tasks']} task";
            } catch (IntegrationException $e) {
                $source->update(['last_error' => $e->getMessage()]);
                $errors[] = "\"{$source->title}\": {$e->getMessage()}";
            }
        }
        $msg = $done ? 'Đã cập nhật '.implode(', ', $done).'.' : '';
        if ($errors) {
            return back()->with('status', $msg)->withErrors(['refresh' => 'Chưa cập nhật được '.implode('; ', $errors)]);
        }

        return back()->with('status', $msg ?: 'Chưa có file nào để cập nhật.');
    }

    /** Danh sách file, hoặc chuyển hướng khi chưa kết nối file nào. */
    private function files(Request $request, Company $company)
    {
        $files = ProgressSource::where('company_id', $company->id)->orderBy('id')->get(['id', 'title', 'last_imported_at', 'last_error']);
        if ($files->isEmpty() && $request->user()->isStaff()) {
            return redirect()->route('progress.setup.index')->with('status', 'Kết nối Google Sheet tiến độ trước.');
        }

        return $files;
    }

    /** @return array{preset: string, from: ?string, to: ?string, label: string} */
    private function range(Request $request): array
    {
        // Nhập ngày cụ thể thì luôn là khoảng tuỳ chọn; không thì theo nút chọn nhanh (mặc định 1 tháng)
        $preset = $request->filled('from') || $request->filled('to') ? 'custom' : $request->input('range', '1m');
        $today = CarbonImmutable::today();
        if ($preset === 'all') {
            return ['preset' => 'all', 'from' => null, 'to' => null, 'label' => 'Tất cả thời gian'];
        }
        if ($preset === 'custom') {
            $from = $this->date($request->input('from'));
            $to = $this->date($request->input('to'));
            if ($from && $to && $from > $to) {
                [$from, $to] = [$to, $from];
            }

            return ['preset' => 'custom', 'from' => $from, 'to' => $to,
                'label' => ($from ? CarbonImmutable::parse($from)->format('d/m/Y') : '…').' – '.($to ? CarbonImmutable::parse($to)->format('d/m/Y') : '…')];
        }
        $from = match ($preset) {
            '3m' => $today->subMonthsNoOverflow(3),
            '6m' => $today->subMonthsNoOverflow(6),
            '1y' => $today->subYear(),
            default => $today->subMonthNoOverflow(),
        };
        $preset = isset(self::PRESETS[$preset]) ? $preset : '1m';

        return ['preset' => $preset, 'from' => $from->toDateString(), 'to' => $today->toDateString(),
            'label' => self::PRESETS[$preset].' qua ('.$from->format('d/m/Y').' – '.$today->format('d/m/Y').')'];
    }

    /**
     * Task thuộc khoảng ngày khi khoảng thời gian của task (bắt đầu → kết thúc, ưu tiên ngày dự kiến,
     * thiếu thì dùng ngày thực tế) giao với khoảng đã chọn.
     */
    private function query(Company $company, array $range, ?string $channel): Builder
    {
        return ProgressTask::where('company_id', $company->id)
            ->when($range['to'], fn ($q, $to) => $q->whereRaw('COALESCE(plan_start, actual_start, plan_end, actual_end) <= ?', [$to]))
            ->when($range['from'], fn ($q, $from) => $q->whereRaw('COALESCE(plan_end, actual_end, plan_start, actual_start) >= ?', [$from]))
            ->when($channel, fn ($q) => $channel === '__none__' ? $q->whereNull('channel') : $q->where('channel', $channel));
    }

    private function channelOptions(Company $company)
    {
        return ProgressTask::where('company_id', $company->id)->whereNotNull('channel')->distinct()->orderBy('channel')->pluck('channel');
    }

    private function filters(Request $request, array $range): array
    {
        return array_filter([
            'range' => $range['preset'] === '1m' ? null : $range['preset'],
            'from' => $range['preset'] === 'custom' ? $range['from'] : null,
            'to' => $range['preset'] === 'custom' ? $range['to'] : null,
            'channel' => $request->input('channel'),
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function date(?string $value): ?string
    {
        try {
            return $value ? CarbonImmutable::parse($value)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
