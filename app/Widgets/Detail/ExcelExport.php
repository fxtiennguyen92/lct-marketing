<?php

namespace App\Widgets\Detail;

use Carbon\CarbonImmutable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Ghi các bảng chi tiết ra file .xlsx (mỗi bảng một sheet).
 * Số giữ nguyên kiểu số để Excel tính toán được; tỷ lệ đổi sang % (3,12 thay vì 0,0312).
 */
class ExcelExport
{
    /** @param  list<array>  $tables */
    public static function write(array $tables, string $path, array $meta = []): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $bold = (new Style)->setFontBold();
        $muted = (new Style)->setFontItalic()->setFontColor('6B7280');

        foreach (array_values($tables) as $i => $table) {
            if ($i > 0) {
                $writer->addNewSheetAndMakeItCurrent();
            }
            $writer->getCurrentSheet()->setName(self::sheetName($table['title'] ?? 'Dữ liệu', $i));

            if ($meta) {
                foreach ($meta as $line) {
                    $writer->addRow(Row::fromValues([$line], $muted));
                }
                $writer->addRow(Row::fromValues([]));
            }

            $columns = $table['columns'];
            $writer->addRow(Row::fromValues(array_map(fn ($c) => self::header($c), $columns), $bold));
            foreach ($table['rows'] as $row) {
                $writer->addRow(Row::fromValues(array_map(
                    fn ($c) => self::cell($row[$c['key']] ?? null, $row[$c['key'].'__format'] ?? $c['format'] ?? 'text', $table['granularity'] ?? 'day'),
                    $columns
                )));
            }
        }

        $writer->close();
    }

    private static function header(array $c): string
    {
        return match ($c['format'] ?? 'text') {
            'percent' => $c['label'].' (%)',
            'duration' => $c['label'].' (giây)',
            default => $c['label'],
        };
    }

    private static function cell(mixed $v, string $format, string $granularity): mixed
    {
        if ($v === null || $v === '') {
            return null;
        }

        return match ($format) {
            'percent' => round((float) $v * 100, 2),
            'position', 'decimal', 'signed_decimal' => round((float) $v, 2),
            'number', 'signed', 'duration' => is_numeric($v) ? round((float) $v, ((float) $v == (int) $v) ? 0 : 2) : $v,
            'date' => self::date((string) $v, $granularity),
            'datetime' => CarbonImmutable::parse($v)->setTimezone(config('app.timezone'))->format('d/m/Y H:i'),
            default => is_scalar($v) ? (string) $v : json_encode($v),
        };
    }

    private static function date(string $iso, string $granularity): string
    {
        $d = CarbonImmutable::parse($iso);

        return match ($granularity) {
            'month' => $d->format('m/Y'),
            'week' => 'Tuần '.$d->format('d/m/Y'),
            default => $d->format('d/m/Y'),
        };
    }

    /** Tên sheet: tối đa 31 ký tự, không chứa : \ / ? * [ ] và không trùng nhau. */
    private static function sheetName(string $title, int $i): string
    {
        $name = trim(preg_replace('/[:\\\\\/?*\[\]]/', ' ', $title));

        return mb_substr(($i > 0 ? ($i + 1).'. ' : '').$name, 0, 31) ?: 'Sheet'.($i + 1);
    }
}
