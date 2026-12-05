<?php

namespace App\Modules\Progress\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Integrations\Google\ServiceAccount;
use App\Integrations\IntegrationException;
use App\Models\Company;
use App\Modules\Progress\Models\ProgressMapping;
use App\Modules\Progress\Models\ProgressSheet;
use App\Modules\Progress\Models\ProgressSource;
use App\Modules\Progress\Support\Cells;
use App\Modules\Progress\Support\ColumnMapper;
use App\Modules\Progress\Support\Fields;
use App\Modules\Progress\Support\Importer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Nguồn dữ liệu → Google Sheet tiến độ.
 * Nhiều file / công ty (vd quý 1, quý 2). Với file đang chọn: danh sách sheet, chọn cột theo từng sheet (tab),
 * lưu bằng AJAX (lỗi không làm mất các ô đã chọn), xem trước, nhập (chỉ thay dữ liệu của file đó).
 */
class SetupController extends Controller
{
    public function __construct(private Importer $importer) {}

    public function index(Request $request, Company $company, ServiceAccount $sa)
    {
        @set_time_limit(120);
        $files = ProgressSource::where('company_id', $company->id)->withCount(['sheets', 'tasks'])->orderByDesc('id')->get();
        $source = $files->firstWhere('id', (int) $request->input('file')) ?? $files->first();

        $tabs = [];
        $mappings = [];
        if ($source) {
            $sheets = $source->sheets()->get();
            $models = $source->mappings()->get()->keyBy('signature');
            foreach ($sheets as $sheet) {
                $mapping = $sheet->signature ? $models[$sheet->signature] ?? null : null;
                $disabled = ! $sheet->included ? 'Sheet đang để "Bỏ qua" ở bảng trên' : ($sheet->status !== 'ok' || ! $mapping ? 'Không tìm thấy dòng tiêu đề có STT' : null);
                $profile = [];
                if (! $disabled) {
                    try {
                        $rows = $this->importer->rows($source, $sheet);
                        $profile = ColumnMapper::profile($rows, $sheet->data_start_row - 1, $sheet->header_col - 1, count($mapping->labels));
                    } catch (IntegrationException $e) {
                        // không đọc được lúc này: vẫn chọn cột được, chỉ thiếu gợi ý kiểu dữ liệu
                    }
                }
                $tabs[] = [
                    'sheet' => $sheet,
                    'mapping' => $mapping,
                    'disabled' => $disabled,
                    'profile' => $profile,
                    'columns' => $mapping ? collect($mapping->labels)->map(fn ($label, $i) => [
                        'value' => (string) $i,
                        'text' => Cells::columnLetter($sheet->header_col - 1 + $i).' · '.($label !== '' ? $label : '(không tên)').(isset($profile[$i]) ? ' — '.$profile[$i]['hint'] : ''),
                    ])->all() : [],
                    'shared' => $mapping ? $sheets->where('signature', $sheet->signature)->where('id', '!=', $sheet->id)->pluck('title')->all() : [],
                    'warnings' => $mapping && $profile ? ColumnMapper::typeWarnings($mapping->mapping, $profile, $mapping->labels) : [],
                ];
                if ($mapping) {
                    $mappings[$mapping->id] = [
                        'map' => collect(array_keys(Fields::ALL))->mapWithKeys(fn ($f) => [$f => isset($mapping->mapping[$f]) && $mapping->mapping[$f] !== null ? (string) $mapping->mapping[$f] : ''])->all(),
                        'confirmed' => $mapping->confirmed,
                        'url' => route('progress.setup.mappings.update', $mapping),
                    ];
                }
            }
        }

        return view('progress::setup.index', [
            'company' => $company,
            'files' => $files,
            'source' => $source,
            'tabs' => $tabs,
            'mappings' => $mappings,
            'saEmail' => $sa->email(),
            'saConfigured' => $sa->configured(),
        ]);
    }

    public function check(Request $request, Company $company)
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:500']]);
        @set_time_limit(120);
        try {
            $r = $this->importer->check($company, trim($data['url']));
        } catch (IntegrationException|\InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['url' => $e->getMessage()]);
        }

        $msg = "Đọc được file \"{$r['title']}\": {$r['timeline']} sheet Timeline.";
        if ($r['others']) {
            $msg .= ' Bỏ qua '.count($r['others']).' sheet không bắt đầu bằng "Timeline " ('.implode(', ', array_slice($r['others'], 0, 5)).(count($r['others']) > 5 ? '…' : '').').';
        }

        return redirect()->route('progress.setup.index', ['file' => $r['source']->id])->with('status', $msg);
    }

    public function settings(Request $request, Company $company, ProgressSource $source)
    {
        $this->own($company, $source);
        $data = $request->validate(['default_year' => ['nullable', 'integer', 'between:2000,2100']]);
        $source->update(['default_year' => $data['default_year'] ?? null]);

        return back()->with('status', 'Đã lưu.');
    }

    public function toggleSheet(Company $company, ProgressSheet $sheet)
    {
        $this->own($company, $sheet->source);
        $sheet->update(['included' => ! $sheet->included]);

        return back()->with('status', ($sheet->included ? 'Sẽ nhập' : 'Bỏ qua').' sheet "'.$sheet->title.'".');
    }

    /** Lưu cách chọn cột (AJAX). Một cột có thể dùng cho nhiều trường. */
    public function saveMapping(Request $request, Company $company, ProgressMapping $mapping): JsonResponse
    {
        $source = ProgressSource::findOrFail($mapping->source_id);
        $this->own($company, $source);
        $width = count($mapping->labels);
        $input = (array) $request->input('map', []);

        $map = [];
        $errors = [];
        foreach (Fields::ALL as $f => $def) {
            $v = $input[$f] ?? null;
            if ($v === null || $v === '') {
                $map[$f] = null;
            } elseif (! is_numeric($v) || (int) $v < 0 || (int) $v >= $width) {
                $errors[$f] = 'Cột không hợp lệ.';
            } else {
                $map[$f] = (int) $v;
            }
        }
        if ($map['task'] === null && ! $errors) {
            $errors['task'] = 'Cần chọn cột Công việc.';
        }
        if ($errors) {
            return response()->json(['ok' => false, 'message' => 'Chưa lưu: kiểm tra các ô báo lỗi.', 'errors' => $errors], 422);
        }

        $mapping->update(['mapping' => $map, 'confirmed' => true]);

        $warnings = [];
        if ($sheet = $mapping->sheets()->where('included', true)->first()) {
            try {
                $profile = ColumnMapper::profile($this->importer->rows($source, $sheet), $sheet->data_start_row - 1, $sheet->header_col - 1, $width);
                $warnings = ColumnMapper::typeWarnings($map, $profile, $mapping->labels);
            } catch (IntegrationException $e) {
                // bỏ qua gợi ý
            }
        }
        $count = $mapping->sheets()->count();

        return response()->json([
            'ok' => true,
            'message' => 'Đã lưu'.($count > 1 ? " (áp dụng cho {$count} sheet cùng tiêu đề)" : '').'.',
            'warnings' => $warnings,
        ]);
    }

    public function preview(Company $company, ProgressSheet $sheet)
    {
        $source = $this->own($company, $sheet->source);
        @set_time_limit(120);
        $mapping = $sheet->mapping();
        try {
            $entries = $this->importer->preview($source, $sheet);
        } catch (IntegrationException $e) {
            return redirect()->route('progress.setup.index', ['file' => $source->id])->withErrors(['url' => $e->getMessage()]);
        }

        return view('progress::setup.preview', [
            'source' => $source,
            'sheet' => $sheet,
            'mapping' => $mapping,
            'entries' => $entries,
            'counts' => collect($entries)->countBy('type'),
            'warnings' => collect($entries)->sum(fn ($e) => count($e['warnings'])),
            'letter' => fn (?int $offset) => $offset === null ? null : Cells::columnLetter($sheet->header_col - 1 + $offset),
        ]);
    }

    public function import(Company $company, ProgressSource $source)
    {
        $this->own($company, $source);
        @set_time_limit(300);
        try {
            $s = $this->importer->import($source);
        } catch (IntegrationException $e) {
            $source->update(['last_error' => $e->getMessage()]);

            return back()->withErrors(['url' => $e->getMessage()]);
        }
        $msg = "Đã nhập {$s['tasks']} task từ {$s['sheets']} sheet của file \"{$source->title}\" (dữ liệu các file khác giữ nguyên)".($s['warnings'] ? ", {$s['warnings']} ô cần xem lại" : '').'.';
        if ($s['skipped']) {
            $msg .= ' Bỏ qua: '.implode('; ', $s['skipped']).'.';
        }

        return back()->with('status', $msg);
    }

    public function destroy(Company $company, ProgressSource $source)
    {
        $this->own($company, $source);
        $title = $source->title;
        $source->delete();

        return redirect()->route('progress.setup.index')->with('status', "Đã xoá file \"{$title}\" và dữ liệu tiến độ đã nhập từ file này.");
    }

    private function own(Company $company, ProgressSource $source): ProgressSource
    {
        abort_unless($source->company_id === $company->id, 404);

        return $source;
    }
}
