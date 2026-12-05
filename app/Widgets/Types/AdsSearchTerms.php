<?php

namespace App\Widgets\Types;

use App\Models\Company;
use App\Support\DateRange;

class AdsSearchTerms extends AdsWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);
        $rows = $this->rows($src, 'search_term', 'term', $range, sort: 'clicks');
        if (! $rows) {
            return $this->empty('Chưa có từ khoá tìm kiếm (chỉ có ở chiến dịch Tìm kiếm và Mua sắm).');
        }
        // Từ khoá tốn tiền nhưng chưa ra chuyển đổi: ứng viên để thêm từ khoá phủ định
        $waste = array_filter($rows, fn ($r) => ($r['conversions'] ?? 0) < 0.01);
        $wasteCost = array_sum(array_column($waste, 'cost'));
        $total = array_sum(array_column($rows, 'cost'));

        return [
            'kind' => 'table',
            'columns' => [
                ['key' => 'term', 'label' => 'Từ khoá khách gõ'],
                ['key' => 'clicks', 'label' => 'Click', 'format' => 'number', 'align' => 'right', 'bar' => true],
                ['key' => 'cost', 'label' => $this->money($src, 'Chi phí'), 'format' => 'money', 'align' => 'right'],
                ['key' => 'conversions', 'label' => 'Chuyển đổi', 'format' => 'decimal', 'align' => 'right'],
                ['key' => 'cpa', 'label' => 'CPA', 'format' => 'money', 'align' => 'right'],
            ],
            'rows' => array_slice($rows, 0, $this->limit($settings, 15)),
            'note' => $wasteCost > 0 && $total > 0
                ? round($wasteCost / $total * 100).'% chi phí từ khoá rơi vào '.count($waste).' từ chưa có chuyển đổi nào. Xem trang chi tiết để chọn từ khoá phủ định.'
                : null,
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);
        $rows = $this->rows($src, 'search_term', 'term', $range, sort: 'cost');

        return [['title' => 'Từ khoá tìm kiếm', 'columns' => $this->columns($src, 'term', 'Từ khoá khách gõ', $this->hasValue($src, $range)), 'rows' => $rows]];
    }

    public function detailChart(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);

        return $this->topBars($this->rows($src, 'search_term', 'term', $range, sort: 'clicks'), 'term', ['clicks' => 'Click', 'conversions' => 'Chuyển đổi']);
    }
}
