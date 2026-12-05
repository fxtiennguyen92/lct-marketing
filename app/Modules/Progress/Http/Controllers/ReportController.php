<?php

namespace App\Modules\Progress\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Progress\Models\ProgressSource;
use App\Modules\Progress\Models\ProgressTask;
use App\Modules\Progress\Support\Report;
use Illuminate\Http\Request;

/** Tiến độ thực hiện: báo cáo tổng thể, theo kênh, theo sheet, và danh sách task. */
class ReportController extends Controller
{
    public function index(Request $request, Company $company)
    {
        $files = ProgressSource::where('company_id', $company->id)->orderBy('id')->get(['id', 'title', 'last_imported_at']);
        if ($files->isEmpty()) {
            return $request->user()->isStaff()
                ? redirect()->route('progress.setup.index')->with('status', 'Kết nối Google Sheet tiến độ trước.')
                : abort(404);
        }
        $today = now()->toDateString();
        $file = $request->input('file');
        $sheet = $request->input('sheet');
        $channel = $request->input('channel');

        $base = ProgressTask::where('company_id', $company->id)
            ->when($file, fn ($q) => $q->where('source_id', $file))
            ->when($sheet, fn ($q) => $q->where('sheet_title', $sheet))
            ->when($channel, fn ($q) => $channel === '__none__' ? $q->whereNull('channel') : $q->where('channel', $channel));
        $tasks = (clone $base)->get(['id', 'sheet_title', 'channel', 'status', 'plan_start', 'plan_end', 'actual_start', 'actual_end',
            'start_delay_days', 'end_delay_days', 'completion_percent']);

        $list = (clone $base)
            ->when($request->input('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->input('late') === 'start', fn ($q) => $q->startLate($today))
            ->when($request->input('late') === 'end', fn ($q) => $q->endLate($today))
            ->when($request->input('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('task', 'like', "%{$s}%")->orWhere('group_name', 'like', "%{$s}%")))
            ->with('source:id,title')->orderBy('source_id')->orderBy('sheet_title')->orderBy('row_number')
            ->paginate(50)->withQueryString();

        return view('progress::report.index', [
            'company' => $company,
            'files' => $files,
            'today' => $today,
            'summary' => Report::summarize($tasks, $today),
            'channels' => Report::byChannel($tasks, $today),
            'sheets' => Report::bySheet($tasks, $today),
            'list' => $list,
            'sheetOptions' => ProgressTask::where('company_id', $company->id)->when($file, fn ($q) => $q->where('source_id', $file))->distinct()->orderBy('sheet_title')->pluck('sheet_title'),
            'channelOptions' => ProgressTask::where('company_id', $company->id)->whereNotNull('channel')->distinct()->orderBy('channel')->pluck('channel'),
            'filters' => $request->only(['file', 'sheet', 'channel', 'status', 'late', 'q']),
        ]);
    }
}
