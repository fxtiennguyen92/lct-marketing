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
use Illuminate\Http\Request;

/** Nguồn dữ liệu → Google Sheet tiến độ: dán link, kiểm tra, chọn cột, xem trước, nhập. */
class SetupController extends Controller
{
    public function __construct(private Importer $importer) {}

    public function index(Request $request, Company $company, ServiceAccount $sa)
    {
        @set_time_limit(120);
        $source = ProgressSource::where('company_id', $company->id)->first();
        $mappings = [];
        if ($source) {
            $sheets = $source->sheets()->get();
            foreach ($source->mappings()->get() as $i => $m) {
                $using = $sheets->where('signature', $m->signature)->values();
                $first = $using->first();
                $profile = [];
                if ($first) {
                    try {
                        $rows = $this->importer->rows($source, $first);
                        $profile = ColumnMapper::profile($rows, $first->data_start_row - 1, $first->header_col - 1, count($m->labels));
                    } catch (IntegrationException $e) {
                        // không đọc được lúc này: vẫn cho chỉnh, chỉ thiếu gợi ý kiểu dữ liệu
                    }
                }
                $mappings[] = [
                    'model' => $m,
                    'name' => 'Mẫu cột '.chr(65 + $i),
                    'sheets' => $using,
                    'first' => $first,
                    'profile' => $profile,
                    'warnings' => ColumnMapper::typeWarnings($m->mapping, $profile, $m->labels),
                ];
            }
        }

        return view('progress::setup.index', [
            'company' => $company,
            'source' => $source,
            'sheets' => $source?->sheets()->get() ?? collect(),
            'mappings' => $mappings,
            'mappingNames' => collect($mappings)->mapWithKeys(fn ($m) => [$m['model']->signature => $m['name']]),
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
            ProgressSource::where('company_id', $company->id)->update(['last_error' => $e->getMessage()]);

            return back()->withInput()->withErrors(['url' => $e->getMessage()]);
        }

        $msg = "Đọc được file \"{$r['title']}\": {$r['timeline']} sheet Timeline.";
        if ($r['others']) {
            $msg .= ' Bỏ qua '.count($r['others']).' sheet khác ('.implode(', ', array_slice($r['others'], 0, 5)).(count($r['others']) > 5 ? '…' : '').').';
        }
        if (! $r['timeline']) {
            $msg .= ' Không có sheet nào bắt đầu bằng "Timeline".';
        }

        return back()->with('status', $msg);
    }

    public function settings(Request $request, Company $company)
    {
        $source = $this->source($company);
        $data = $request->validate(['default_year' => ['nullable', 'integer', 'between:2000,2100']]);
        $source->update(['auto_sync' => $request->boolean('auto_sync'), 'default_year' => $data['default_year'] ?? null]);

        return back()->with('status', 'Đã lưu.');
    }

    public function toggleSheet(Company $company, ProgressSheet $sheet)
    {
        $this->own($company, $sheet->source_id);
        $sheet->update(['included' => ! $sheet->included]);

        return back()->with('status', ($sheet->included ? 'Sẽ nhập' : 'Bỏ qua').' sheet "'.$sheet->title.'".');
    }

    public function saveMapping(Request $request, Company $company, ProgressMapping $mapping)
    {
        $this->own($company, $mapping->source_id);
        $width = count($mapping->labels);
        $rules = [];
        foreach (array_keys(Fields::ALL) as $f) {
            $rules["map.{$f}"] = ['nullable', 'integer', 'min:0', 'max:'.($width - 1)];
        }
        $data = $request->validate($rules);
        $map = [];
        foreach (array_keys(Fields::ALL) as $f) {
            $v = $data['map'][$f] ?? null;
            $map[$f] = $v === null || $v === '' ? null : (int) $v;
        }
        // Một cột chỉ được dùng cho một trường
        $dupes = collect($map)->filter(fn ($v) => $v !== null)->countBy()->filter(fn ($n) => $n > 1)->keys();
        if ($dupes->isNotEmpty()) {
            return back()->withErrors(['map' => 'Một cột đang được chọn cho nhiều trường: '.$dupes->map(fn ($i) => $mapping->labels[$i] ?? $i)->implode(', ').'.']);
        }
        $mapping->update(['mapping' => $map, 'confirmed' => true]);

        if ($request->input('then') === 'preview' && ($sheet = $mapping->sheets()->first())) {
            return redirect()->route('progress.setup.sheets.preview', $sheet)->with('status', 'Đã lưu cách chọn cột.');
        }

        return back()->with('status', 'Đã lưu cách chọn cột. Bấm "Nhập dữ liệu" để đưa vào hệ thống.');
    }

    public function preview(Company $company, ProgressSheet $sheet)
    {
        $source = $this->own($company, $sheet->source_id);
        @set_time_limit(120);
        $mapping = $sheet->mapping();
        try {
            $entries = $this->importer->preview($source, $sheet);
        } catch (IntegrationException $e) {
            return redirect()->route('progress.setup.index')->withErrors(['url' => $e->getMessage()]);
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

    public function import(Company $company)
    {
        $source = $this->source($company);
        @set_time_limit(300);
        try {
            $s = $this->importer->import($source);
        } catch (IntegrationException $e) {
            $source->update(['last_error' => $e->getMessage()]);

            return back()->withErrors(['url' => $e->getMessage()]);
        }
        $msg = "Đã nhập {$s['tasks']} task từ {$s['sheets']} sheet".($s['warnings'] ? ", {$s['warnings']} ô cần xem lại" : '').'.';
        if ($s['skipped']) {
            $msg .= ' Bỏ qua: '.implode('; ', $s['skipped']).'.';
        }

        return back()->with('status', $msg);
    }

    public function destroy(Company $company)
    {
        $this->source($company)->delete();

        return redirect()->route('progress.setup.index')->with('status', 'Đã xoá kết nối Google Sheet và dữ liệu tiến độ đã nhập.');
    }

    private function source(Company $company): ProgressSource
    {
        return ProgressSource::where('company_id', $company->id)->firstOrFail();
    }

    private function own(Company $company, int $sourceId): ProgressSource
    {
        $source = $this->source($company);
        abort_unless($source->id === $sourceId, 404);

        return $source;
    }
}
