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
 *   index  báo cáo tổng thể + theo kênh, lọc theo từ ngày – đến ngày (mặc định 1 tháng) và kênh
 *   tasks  chi tiết từng task (mới nhất trước), lọc theo ngày, kênh, trạng thái
 *   refresh  (quản trị/quản lý) đọc lại mọi file Google Sheet của công ty
 */
class ReportController extends Controller
{
    /** Ô lọc theo cột chữ; giá trị "__none__" = ô trống trong file. */
    public const FILTER_FIELDS = ['channel', 'business', 'work_group'];

    public function index(Request $request, Company $company)
    {
        $files = $this->files($request, $company);
        if ($files instanceof Response) {
            return $files;
        }
        $range = $this->range($request);
        $today = now()->toDateString();
        $tasks = $this->query($company, $range, $request)
            ->get(['id', 'channel', 'work_group', 'business', 'status', 'plan_start', 'plan_end', 'actual_start', 'actual_end', 'start_delay_days', 'end_delay_days', 'completion_percent']);

        return view('progress::report.index', [
            'company' => $company,
            'files' => $files,
            'range' => $range,
            'today' => $today,
            'summary' => Report::summarize($tasks, $today),
            'channels' => Report::byField($tasks, 'channel', $today),
            'businesses' => Report::byField($tasks, 'business', $today),
            'workGroups' => Report::shares($tasks, 'work_group'),
            'options' => $this->options($company),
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

        $list = $this->query($company, $range, $request)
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
            'options' => $this->options($company),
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

    /**
     * Khoảng ngày lọc: từ ngày – đến ngày, mặc định 1 tháng gần nhất. Thiếu một đầu thì đầu đó để mở.
     *
     * @return array{from: ?string, to: ?string, label: string}
     */
    private function range(Request $request): array
    {
        $today = CarbonImmutable::today();
        if ($request->hasAny(['from', 'to'])) {
            $from = $this->date($request->input('from'));
            $to = $this->date($request->input('to'));
            if ($from && $to && $from > $to) {
                [$from, $to] = [$to, $from];
            }
        } else {
            $from = $today->subMonthNoOverflow()->toDateString();
            $to = $today->toDateString();
        }
        $fmt = fn ($d) => $d ? CarbonImmutable::parse($d)->format('d/m/Y') : '…';

        return ['from' => $from, 'to' => $to, 'label' => $from || $to ? $fmt($from).' – '.$fmt($to) : 'Tất cả thời gian'];
    }

    /**
     * Task thuộc khoảng ngày khi khoảng thời gian của task (bắt đầu → kết thúc, ưu tiên ngày dự kiến,
     * thiếu thì dùng ngày thực tế) giao với khoảng đã chọn.
     */
    private function query(Company $company, array $range, Request $request): Builder
    {
        $q = ProgressTask::where('company_id', $company->id)
            ->when($range['to'], fn ($q, $to) => $q->whereRaw('COALESCE(plan_start, actual_start, plan_end, actual_end) <= ?', [$to]))
            ->when($range['from'], fn ($q, $from) => $q->whereRaw('COALESCE(plan_end, actual_end, plan_start, actual_start) >= ?', [$from]));
        foreach (self::FILTER_FIELDS as $field) {
            $value = $request->input($field);
            if (is_string($value) && $value !== '') {
                $value === '__none__' ? $q->whereNull($field) : $q->where($field, $value);
            }
        }

        return $q;
    }

    /** Giá trị có trong dữ liệu của công ty, cho các ô lọc Kênh / Nghiệp vụ / Nhóm việc. */
    private function options(Company $company): array
    {
        $values = fn (string $field) => ProgressTask::where('company_id', $company->id)->whereNotNull($field)->distinct()->orderBy($field)->pluck($field);

        return ['channel' => $values('channel'), 'business' => $values('business'), 'work_group' => $values('work_group')];
    }

    /** Tham số lọc giữ lại khi chuyển giữa trang tổng quan và chi tiết. */
    private function filters(Request $request, array $range): array
    {
        return [
            'from' => $range['from'] ?? '',
            'to' => $range['to'] ?? '',
        ] + array_filter($request->only(self::FILTER_FIELDS), fn ($v) => $v !== null && $v !== '');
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
