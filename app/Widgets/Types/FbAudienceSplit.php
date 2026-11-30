<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Widgets\BaseWidget;
use App\Widgets\Detail\DetailTables;

/** Lượt xem từ người đã theo dõi Page so với người chưa theo dõi (breakdown is_from_followers của page_media_view). */
class FbAudienceSplit extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Facebook);
        if (! $src || ! $this->metrics->has($src, 'page_media_view', $range, 'is_from_followers')) {
            return $this->empty('Chưa có số liệu tách người theo dõi. Số liệu sẽ có sau lần đồng bộ tới.');
        }

        $followers = array_values($this->metrics->series($src, 'page_media_view', $range, 'is_from_followers', '1'));
        $others = array_values($this->metrics->series($src, 'page_media_view', $range, 'is_from_followers', '0'));
        $share = array_map(fn ($f, $o) => ($f + $o) > 0 ? round($f / ($f + $o), 4) : null, $followers, $others);

        $sf = array_sum($followers);
        $so = array_sum($others);
        $total = $sf + $so;

        $result = [
            'kind' => 'line',
            'x' => $range->dates(),
            'series' => [
                ['name' => 'Người đã theo dõi', 'data' => $followers, 'type' => 'bar', 'axis' => 0, 'stack' => 'aud'],
                ['name' => 'Người chưa theo dõi', 'data' => $others, 'type' => 'bar', 'axis' => 0, 'stack' => 'aud', 'tone' => 'neutral', 'soft' => true],
                ['name' => '% từ người theo dõi', 'data' => $share, 'type' => 'line', 'axis' => 1, 'tone' => 'ink', 'ratio' => ['num' => [0], 'den' => [0, 1]]],
            ],
            'axes' => [['format' => 'number'], ['format' => 'percent']],
            'summary' => [
                ['label' => 'Từ người đã theo dõi', 'value' => $total > 0 ? $sf / $total : null, 'format' => 'percent'],
                ['label' => 'Từ người chưa theo dõi', 'value' => $total > 0 ? $so / $total : null, 'format' => 'percent'],
                ['label' => 'Lượt xem từ người chưa theo dõi', 'value' => $so, 'format' => 'number'],
            ],
            'note' => 'Tỷ lệ chưa theo dõi cao nghĩa là nội dung đang tiếp cận người mới; tỷ lệ theo dõi cao nghĩa là chủ yếu phục vụ khán giả quen.',
        ];

        if ($prev = $range->previous()) {
            $pf = $this->metrics->sum($src, 'page_media_view', $prev, 'is_from_followers');
            if ($pf > 0) {
                $prevFollowers = array_sum($this->metrics->series($src, 'page_media_view', $prev, 'is_from_followers', '1'));
                $prevShare = $prevFollowers / $pf;
                // Chênh lệch theo điểm phần trăm so với kỳ trước
                $result['summary'][1]['delta'] = $total > 0 ? round((($so / $total) - (1 - $prevShare)) * 100, 1) : null;
                $result['summary'][1]['delta_unit'] = 'pt';
            }
        }

        return $result;
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Facebook);
        if (! $src) {
            return [];
        }
        $daily = $this->daily($src, [
            'followers' => ['page_media_view', 'is_from_followers', '1'],
            'others' => ['page_media_view', 'is_from_followers', '0'],
        ], $range);
        foreach ($daily as &$row) {
            $row['total'] = ($row['followers'] ?? 0) + ($row['others'] ?? 0);
        }
        unset($row);

        return [DetailTables::byDate('Lượt xem theo người theo dõi', [
            ['key' => 'followers', 'label' => 'Từ người đã theo dõi', 'format' => 'number'],
            ['key' => 'others', 'label' => 'Từ người chưa theo dõi', 'format' => 'number'],
            ['key' => 'total', 'label' => 'Tổng lượt xem', 'format' => 'number'],
            ['key' => 'share_f', 'label' => '% đã theo dõi', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'followers', 'den' => 'total'],
            ['key' => 'share_o', 'label' => '% chưa theo dõi', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'others', 'den' => 'total'],
        ], $daily, $range->group)];
    }
}
