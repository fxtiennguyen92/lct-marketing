<?php

namespace App\Widgets\Types;

use App\Models\Company;
use App\Support\DateRange;

class AdsCampaigns extends AdsWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);
        $rows = $this->rows($src, 'campaign', 'campaign', $range);
        if (! $rows) {
            return $this->empty();
        }

        return [
            'kind' => 'table',
            'columns' => $this->columns($src, 'campaign', 'Chiến dịch', $this->hasValue($src, $range), compact: true),
            'rows' => array_slice($rows, 0, $this->limit($settings, 10)),
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);

        return [['title' => 'Chiến dịch', 'columns' => $this->columns($src, 'campaign', 'Chiến dịch', $this->hasValue($src, $range)),
            'rows' => $this->rows($src, 'campaign', 'campaign', $range)]];
    }

    public function detailChart(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);

        return $this->topBars($this->rows($src, 'campaign', 'campaign', $range), 'campaign', ['cost' => $this->money($src, 'Chi phí')], 'money');
    }
}
