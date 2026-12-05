<?php

namespace App\Modules\Progress\Support;

use App\Models\Company;
use App\Modules\Progress\Models\ProgressMapping;
use App\Modules\Progress\Models\ProgressSheet;
use App\Modules\Progress\Models\ProgressSource;
use App\Modules\Progress\Models\ProgressTask;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Kiểm tra file → nhận diện sheet và tiêu đề cột → (người dùng xác nhận cách ánh xạ) → nhập vào progress_tasks.
 * Một công ty có thể có nhiều file (vd quý 1, quý 2): nhập file nào chỉ thay dữ liệu của file đó.
 *
 * Chỉ nhập các sheet đang bật và có mẫu cột đã được xác nhận, để số liệu vào database luôn đúng.
 * Mẫu cột mới (sheet mới với tiêu đề khác) được tự ánh xạ nhưng chờ xác nhận, không tự nhập.
 */
class Importer
{
    public function __construct(private SheetsClient $client) {}

    /** Chỉ đọc sheet có tên bắt đầu bằng "Timeline " (có dấu cách), vd "Timeline T12", "Timeline Q1 2027". */
    public static function isTimeline(string $title): bool
    {
        return (bool) preg_match('/^timeline\s+\S/iu', ltrim($title));
    }

    /** Đọc file, cập nhật danh sách sheet Timeline và mẫu cột. */
    public function check(Company $company, string $url): array
    {
        $id = SheetsClient::spreadsheetId($url);
        if (! $id) {
            throw new \InvalidArgumentException('Link không phải link Google Sheet (cần dạng https://docs.google.com/spreadsheets/d/…).');
        }
        $meta = $this->client->meta($id);
        $timeline = collect($meta['sheets'])->filter(fn ($s) => self::isTimeline($s['title']))->values();
        $others = collect($meta['sheets'])->reject(fn ($s) => self::isTimeline($s['title']))->pluck('title')->values()->all();

        // Mỗi file một nguồn riêng: kiểm tra lại file đã có thì cập nhật, file mới thì thêm (không đụng dữ liệu file khác)
        $source = ProgressSource::firstOrNew(['company_id' => $company->id, 'spreadsheet_id' => $id]);
        $source->fill(['url' => $url, 'spreadsheet_id' => $id, 'title' => $meta['title'], 'last_checked_at' => now(), 'last_error' => null])->save();

        $values = $this->client->values($id, $timeline->pluck('title')->all());
        $this->remember($source, $values);
        $this->syncSheets($source, $timeline->all(), $values);

        return ['source' => $source, 'title' => $meta['title'], 'timeline' => $timeline->count(), 'others' => $others];
    }

    /** Ô của một sheet (cache 30 phút sau lần đọc gần nhất). */
    public function rows(ProgressSource $source, ProgressSheet $sheet, bool $fresh = false): array
    {
        $key = $this->cacheKey($source, $sheet->title);
        if (! $fresh && ($rows = Cache::get($key)) !== null) {
            return $rows;
        }
        $rows = $this->client->values($source->spreadsheet_id, [$sheet->title])[$sheet->title] ?? [];
        Cache::put($key, $rows, now()->addMinutes(30));

        return $rows;
    }

    /** Kết quả đọc một sheet với cách ánh xạ hiện tại (để xem trước). */
    public function preview(ProgressSource $source, ProgressSheet $sheet, ?array $mapping = null): array
    {
        $map = $mapping ?? $sheet->mapping()?->mapping;
        if (! $map || ! $sheet->header_row) {
            return [];
        }

        return RowParser::parse($this->rows($source, $sheet), $sheet->header_col - 1, $sheet->data_start_row - 1, $map, $this->year($source));
    }

    /** Đọc lại file và nhập toàn bộ (thay dữ liệu cũ của file này). */
    public function import(ProgressSource $source): array
    {
        $meta = $this->client->meta($source->spreadsheet_id);
        $timeline = collect($meta['sheets'])->filter(fn ($s) => self::isTimeline($s['title']))->values();
        $values = $this->client->values($source->spreadsheet_id, $timeline->pluck('title')->all());
        $this->remember($source, $values);
        $this->syncSheets($source, $timeline->all(), $values);

        $summary = ['sheets' => 0, 'tasks' => 0, 'groups' => 0, 'warnings' => 0, 'skipped' => []];
        $now = now();
        $rows = [];
        foreach ($source->sheets()->get() as $sheet) {
            if (! $sheet->included) {
                continue;
            }
            $mapping = $sheet->mapping();
            if ($sheet->status !== 'ok' || ! $mapping) {
                $summary['skipped'][] = "{$sheet->title}: không tìm thấy dòng tiêu đề có STT";

                continue;
            }
            if (! $mapping->confirmed) {
                $summary['skipped'][] = "{$sheet->title}: mẫu cột chưa được xác nhận";

                continue;
            }
            $entries = RowParser::parse($values[$sheet->title] ?? [], $sheet->header_col - 1, $sheet->data_start_row - 1, $mapping->mapping, $this->year($source));
            $count = $warn = 0;
            foreach ($entries as $e) {
                if ($e['type'] === 'group') {
                    $summary['groups']++;
                }
                if ($e['type'] !== 'data') {
                    continue;
                }
                $v = $e['values'];
                $rows[] = [
                    'company_id' => $source->company_id, 'source_id' => $source->id, 'sheet_id' => $sheet->id, 'sheet_title' => $sheet->title,
                    'row_number' => $e['row'], 'group_name' => $e['group'], 'stt' => $v['stt'] ? mb_substr($v['stt'], 0, 30) : null,
                    'channel' => $v['channel'] ? mb_substr($v['channel'], 0, 255) : null,
                    'work_group' => $v['work_group'] ? mb_substr($v['work_group'], 0, 255) : null,
                    'business' => $v['business'] ? mb_substr($v['business'], 0, 255) : null,
                    'task' => $v['task'],
                    'priority' => $v['priority'] ? mb_substr($v['priority'], 0, 60) : null,
                    'plan_start' => $v['plan_start'], 'plan_end' => $v['plan_end'], 'plan_kpi' => $v['plan_kpi'],
                    'plan_kpi_text' => $v['plan_kpi_text'] ? mb_substr($v['plan_kpi_text'], 0, 255) : null,
                    'actual_start' => $v['actual_start'], 'actual_end' => $v['actual_end'], 'actual_kpi' => $v['actual_kpi'],
                    'actual_kpi_text' => $v['actual_kpi_text'] ? mb_substr($v['actual_kpi_text'], 0, 255) : null,
                    'completion_percent' => $v['completion_percent'],
                    'start_delay_days' => $v['start_delay_days'], 'end_delay_days' => $v['end_delay_days'], 'status' => $v['status'],
                    'warnings' => $e['warnings'] ? json_encode($e['warnings'], JSON_UNESCAPED_UNICODE) : null,
                    'imported_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ];
                $count++;
                $warn += count($e['warnings']);
            }
            $sheet->update(['imported_rows' => $count, 'warning_count' => $warn]);
            $summary['sheets']++;
            $summary['tasks'] += $count;
            $summary['warnings'] += $warn;
        }

        DB::transaction(function () use ($source, $rows) {
            ProgressTask::where('source_id', $source->id)->delete();
            foreach (array_chunk($rows, 200) as $chunk) {
                ProgressTask::insert($chunk);
            }
        });
        $source->update(['last_imported_at' => $now, 'last_import_summary' => $summary, 'last_error' => null]);

        return $summary;
    }

    private function syncSheets(ProgressSource $source, array $sheets, array $values): void
    {
        $titles = [];
        foreach ($sheets as $s) {
            $titles[] = $s['title'];
            $rows = $values[$s['title']] ?? [];
            $h = HeaderDetector::detect($rows);
            $sheet = ProgressSheet::firstOrNew(['source_id' => $source->id, 'title' => $s['title']]);
            $sheet->fill([
                'gid' => $s['gid'],
                'status' => $h ? 'ok' : 'no_header',
                'header_row' => $h ? $h['row'] + 1 : null,
                'header_col' => $h ? $h['col'] + 1 : null,
                'data_start_row' => $h ? $h['data_start'] + 1 : null,
                'two_row_header' => $h['two_rows'] ?? false,
                'outside_default_range' => $h['outside'] ?? false,
                'signature' => $h['signature'] ?? null,
                'row_count' => count($rows),
            ])->save();

            if ($h && ! ProgressMapping::where('source_id', $source->id)->where('signature', $h['signature'])->exists()) {
                $auto = ColumnMapper::auto($h['labels']);
                ProgressMapping::create([
                    'source_id' => $source->id, 'signature' => $h['signature'], 'labels' => $h['labels'],
                    'mapping' => $auto['mapping'], 'notes' => $auto['notes'], 'confirmed' => false,
                ]);
            }
        }
        $source->sheets()->whereNotIn('title', $titles ?: ['__none__'])->delete();
        // Mẫu cột không còn sheet nào dùng
        $used = $source->sheets()->pluck('signature')->filter()->unique();
        $source->mappings()->whereNotIn('signature', $used->all() ?: ['__none__'])->delete();
    }

    private function remember(ProgressSource $source, array $values): void
    {
        foreach ($values as $title => $rows) {
            Cache::put($this->cacheKey($source, $title), $rows, now()->addMinutes(30));
        }
    }

    private function cacheKey(ProgressSource $source, string $title): string
    {
        return 'progress:rows:'.$source->id.':'.md5($source->spreadsheet_id.$title);
    }

    private function year(ProgressSource $source): int
    {
        return $source->default_year ?: (int) now()->year;
    }
}
