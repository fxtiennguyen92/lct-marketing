<?php

namespace App\Widgets\Types;

use App\Models\Company;
use App\Support\DateRange;

class AdsCampaignTypes extends AdsWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);
        $rows = $this->rows($src, 'channel_type', 'type', $range, self::CHANNEL_TYPES);
        if (! $rows) {
            return $this->empty();
        }
        $cost = array_sum(array_column($rows, 'cost')) ?: 1;
        $conv = array_sum(array_column($rows, 'conversions')) ?: 1;

        return [
            'kind' => 'bar',
            'horizontal' => true,
            'format' => 'percent',
            'categories' => array_column($rows, 'type'),
            'series' => [
                ['name' => 'Tỷ trọng chi phí', 'data' => array_map(fn ($r) => round($r['cost'] / $cost, 4), $rows)],
                ['name' => 'Tỷ trọng chuyển đổi', 'data' => array_map(fn ($r) => round(($r['conversions'] ?? 0) / $conv, 4), $rows)],
            ],
            'note' => 'Loại chiến dịch có tỷ trọng chuyển đổi cao hơn tỷ trọng chi phí đang tiêu tiền hiệu quả hơn mức trung bình.',
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);

        return [['title' => 'Theo loại chiến dịch', 'columns' => $this->columns($src, 'type', 'Loại chiến dịch', $this->hasValue($src, $range)),
            'rows' => $this->rows($src, 'channel_type', 'type', $range, self::CHANNEL_TYPES)]];
    }
}
