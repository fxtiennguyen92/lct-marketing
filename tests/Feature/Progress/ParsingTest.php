<?php

namespace Tests\Feature\Progress;

use App\Modules\Progress\Support\Cells;
use App\Modules\Progress\Support\ColumnMapper;
use App\Modules\Progress\Support\HeaderDetector;
use App\Modules\Progress\Support\Importer;
use App\Modules\Progress\Support\RowParser;
use PHPUnit\Framework\TestCase;

class ParsingTest extends TestCase
{
    /** Đổi dữ liệu mẫu sang dạng ô {v, f} như SheetsClient trả về. */
    private function cells(array $rows): array
    {
        return array_map(fn ($row) => array_map(fn ($c) => is_array($c) ? ['v' => $c[0], 'f' => (string) $c[1]] : ['v' => $c, 'f' => (string) $c], $row), $rows);
    }

    public function test_only_sheets_named_timeline_space(): void
    {
        foreach (['Timeline T12', 'Timeline Q1 2027', 'TIMELINE cũ', ' Timeline  T1'] as $ok) {
            $this->assertTrue(Importer::isTimeline($ok), $ok);
        }
        foreach (['Timeline', 'Timelines nháp', 'TimelineT12', 'Tổng hợp', 'Kế hoạch Timeline T1'] as $no) {
            $this->assertFalse(Importer::isTimeline($no), $no);
        }
    }

    public function test_cell_parsing(): void
    {
        $this->assertSame('2026-12-01', Cells::date(['v' => FakeSheet::date('2026-12-01')[0], 'f' => '01/12/2026']));
        $this->assertSame('2026-11-05', Cells::date(['v' => '05/11/2026', 'f' => '05/11/2026']));
        $this->assertSame('2026-11-05', Cells::date(['v' => '5/11', 'f' => '5/11'], 2026));
        $this->assertSame('2027-01-02', Cells::date(['v' => '2027-01-02', 'f' => '2027-01-02']));
        $this->assertNull(Cells::date(['v' => 'chưa rõ', 'f' => 'chưa rõ']));
        $this->assertNull(Cells::date(['v' => 45000, 'f' => '45000'])); // số thường, không phải ô ngày
        $this->assertSame(1000.0, Cells::number(['v' => '1.000', 'f' => '1.000']));
        $this->assertSame(1234.5, Cells::number(['v' => '1.234,5', 'f' => '1.234,5']));
        $this->assertSame(4.0, Cells::number(['v' => '4 video', 'f' => '4 video']));
        $this->assertSame(80.0, Cells::percent(['v' => 0.8, 'f' => '80%']));
        $this->assertSame(75.0, Cells::percent(['v' => '75%', 'f' => '75%']));
        $this->assertSame(90.0, Cells::percent(['v' => 0.9, 'f' => '0.9']));
        $this->assertSame('AA', Cells::columnLetter(26));
    }

    public function test_detects_two_row_header_and_maps_plan_actual(): void
    {
        $h = HeaderDetector::detect($this->cells(FakeSheet::newTemplate()));
        $this->assertSame([2, 0, 4, true, false], [$h['row'], $h['col'], $h['data_start'], $h['two_rows'], $h['outside']]);
        $this->assertSame('Dự kiến Start', $h['labels'][4]);
        $this->assertSame('Thực tế KPIs', $h['labels'][9]);

        $m = ColumnMapper::auto($h['labels'])['mapping'];
        $this->assertSame(['stt' => 0, 'channel' => 1, 'work_group' => null, 'business' => null, 'task' => 2, 'priority' => 3, 'plan_start' => 4, 'plan_end' => 5, 'plan_kpi' => 6,
            'actual_start' => 7, 'actual_end' => 8, 'actual_kpi' => 9], $m);
    }

    public function test_current_template_with_work_group_business_and_new_names(): void
    {
        $h = HeaderDetector::detect($this->cells(FakeSheet::currentTemplate()));
        $this->assertTrue($h['two_rows']);
        $this->assertSame('Thực tế Hoàn thành KPIs', $h['labels'][11]);
        $m = ColumnMapper::auto($h['labels'])['mapping'];
        $this->assertSame(['stt' => 0, 'channel' => 1, 'work_group' => 2, 'business' => 3, 'task' => 4, 'priority' => 5, 'plan_start' => 6, 'plan_end' => 7, 'plan_kpi' => 8,
            'actual_start' => 9, 'actual_end' => 10, 'actual_kpi' => 11], $m);

        // Một dòng tiêu đề, không ghi Dự kiến / Thực tế: "Hoàn thành KPIs" vẫn là KPI thực tế, không phải cột ngày
        $single = ['STT', 'Kênh', 'Nhóm công việc', 'Nghiệp vụ', 'Công việc', 'Ưu tiên', 'Ngày bắt đầu', 'Ngày hoàn thành', 'KPIs', 'Ngày bắt đầu', 'Ngày hoàn thành', 'Hoàn thành KPIs', '% KPIs'];
        $m = ColumnMapper::auto($single)['mapping'];
        $this->assertSame([2, 3, 4], [$m['work_group'], $m['business'], $m['task']]);
        $this->assertSame([6, 7, 8, 9, 10, 11], [$m['plan_start'], $m['plan_end'], $m['plan_kpi'], $m['actual_start'], $m['actual_end'], $m['actual_kpi']]);

        // Nhóm việc / Nghiệp vụ gộp ô dọc được lấy theo dòng trên
        $entries = array_values(array_filter(RowParser::parse($this->cells(FakeSheet::currentTemplate()), 0, $h['data_start'], ColumnMapper::auto($h['labels'])['mapping']), fn ($e) => $e['type'] === 'data'));
        $this->assertSame(['Content', 'Sáng tạo nội dung'], [$entries[1]['values']['work_group'], $entries[1]['values']['business']]);
        $this->assertSame(['channel', 'work_group', 'business'], $entries[1]['values']['carried']);
        $this->assertSame('Quảng cáo', $entries[2]['values']['work_group']);
    }

    public function test_single_row_header_with_two_combos_uses_order(): void
    {
        $labels = ['STT', 'Kênh', 'Công việc', 'Ưu tiên', 'Start', 'Deadline', 'KPIs', 'Start', 'Deadline', 'KPIs', '% KPIs'];
        $m = ColumnMapper::auto($labels)['mapping'];
        $this->assertSame([4, 5, 6, 7, 8, 9], [$m['plan_start'], $m['plan_end'], $m['plan_kpi'], $m['actual_start'], $m['actual_end'], $m['actual_kpi']]);
        $this->assertNotContains(10, $m, 'cột % KPIs không được nhận nhầm là KPIs');
    }

    public function test_old_template_leaves_combo_empty_for_user(): void
    {
        $h = HeaderDetector::detect($this->cells(FakeSheet::oldTemplate()));
        $this->assertSame([1, 1], [$h['row'], $h['col']]);
        $auto = ColumnMapper::auto($h['labels']);
        foreach (['plan_start', 'plan_end', 'plan_kpi', 'actual_start', 'actual_end', 'actual_kpi'] as $f) {
            $this->assertNull($auto['mapping'][$f], $f);
        }
        $this->assertArrayNotHasKey('kpi_percent', $auto['mapping']);
        $this->assertCount(5, $auto['notes'], 'thiếu Nhóm việc, Nghiệp vụ + 3 ghi chú cũ');
    }

    public function test_rows_are_classified_and_computed(): void
    {
        $rows = $this->cells(FakeSheet::newTemplate());
        $h = HeaderDetector::detect($rows);
        $entries = RowParser::parse($rows, $h['col'], $h['data_start'], ColumnMapper::auto($h['labels'])['mapping'], 2026);
        $this->assertSame(['group', 'data', 'data', 'header', 'header', 'group', 'data', 'data'], array_column($entries, 'type'));
        $this->assertSame('II. TẾT · Chuẩn bị Tết', $entries[5]['group']);

        $t1 = $entries[1]['values'];
        $this->assertSame(['2026-12-01', '2026-12-10', 10.0, '2026-12-03', '2026-12-12', 8.0], [$t1['plan_start'], $t1['plan_end'], $t1['plan_kpi'], $t1['actual_start'], $t1['actual_end'], $t1['actual_kpi']]);
        $this->assertSame([2, 2, 80.0, 'done'], [$t1['start_delay_days'], $t1['end_delay_days'], $t1['completion_percent'], $t1['status']]);

        $t2 = $entries[2]['values'];
        $this->assertSame('Facebook', $t2['channel']);   // ô gộp dọc
        $this->assertTrue($t2['channel_carried']);
        $this->assertSame([0, null, 50.0, 'in_progress'], [$t2['start_delay_days'], $t2['end_delay_days'], $t2['completion_percent'], $t2['status']]);

        $t3 = $entries[6]['values'];
        $this->assertSame(['2026-11-01', '2026-11-05', 4.0, 'not_started'], [$t3['plan_start'], $t3['plan_end'], $t3['plan_kpi'], $t3['status']]);
        $this->assertSame('TikTok', $t3['channel']);

        $this->assertStringContainsString('không phải ngày', $entries[7]['warnings'][0]);
        $this->assertNull($entries[7]['values']['actual_start']);
    }
}
