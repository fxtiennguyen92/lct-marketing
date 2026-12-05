<?php

namespace App\Widgets\Types;

use App\Models\Company;
use App\Support\DateRange;

class AdsDevices extends AdsWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);
        $rows = $this->rows($src, 'device', 'device', $range, self::DEVICES);
        if (! $rows) {
            return $this->empty();
        }

        return [
            'kind' => 'table',
            'columns' => [
                ['key' => 'device', 'label' => 'Thiết bị'],
                ['key' => 'cost', 'label' => $this->money($src, 'Chi phí'), 'format' => 'money', 'align' => 'right', 'bar' => true],
                ['key' => 'clicks', 'label' => 'Click', 'format' => 'number', 'align' => 'right'],
                ['key' => 'conv_rate', 'label' => 'Tỷ lệ CĐ', 'format' => 'percent', 'align' => 'right'],
                ['key' => 'cpa', 'label' => 'CPA', 'format' => 'money', 'align' => 'right'],
            ],
            'rows' => $rows,
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);

        return [['title' => 'Theo thiết bị', 'columns' => $this->columns($src, 'device', 'Thiết bị', $this->hasValue($src, $range)),
            'rows' => $this->rows($src, 'device', 'device', $range, self::DEVICES)]];
    }

    public function detailChart(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);

        return $this->topBars($this->rows($src, 'device', 'device', $range, self::DEVICES), 'device', ['cost' => $this->money($src, 'Chi phí')], 'money');
    }
}
