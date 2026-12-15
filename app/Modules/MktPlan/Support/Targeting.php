<?php

namespace App\Modules\MktPlan\Support;

/**
 * Target quảng cáo Facebook / LinkedIn. Gợi ý tự động suy ra từ persona (không phải nhập lại),
 * Quản lý xem và sửa được.
 */
class Targeting
{
    public const FB_GENDERS = ['Nữ', 'Nam'];

    // Cấp bậc và quy mô công ty theo bộ lọc của LinkedIn Ads
    public const LI_SENIORITIES = ['Entry', 'Senior', 'Manager', 'Director', 'VP', 'CXO', 'Owner', 'Partner'];

    public const LI_COMPANY_SIZES = ['1–10', '11–50', '51–200', '201–500', '501–1.000', '1.001–5.000', '5.001–10.000', 'Trên 10.000'];

    private const SENIORITY_MAP = [
        'Nhân viên' => ['Entry', 'Senior'],
        'Trưởng nhóm' => ['Senior', 'Manager'],
        'Quản lý' => ['Manager'],
        'Giám đốc' => ['Director', 'VP'],
        'C-level / Chủ doanh nghiệp' => ['CXO', 'Owner', 'Partner'],
    ];

    private const SIZE_MAP = [
        '1–10' => ['1–10'],
        '11–50' => ['11–50'],
        '51–200' => ['51–200'],
        '201–1.000' => ['201–500', '501–1.000'],
        'Trên 1.000' => ['1.001–5.000', '5.001–10.000', 'Trên 10.000'],
    ];

    /** Gợi ý target từ dữ liệu persona. */
    public static function suggest(string $type, array $data): array
    {
        $facebook = [];
        $ages = $data['age_range'] ?? [];
        if ($ages) {
            $bounds = array_map(fn ($r) => array_map('intval', preg_split('/[–+-]/u', $r, -1, PREG_SPLIT_NO_EMPTY)), $ages);
            $facebook['age_min'] = min(array_map(fn ($b) => $b[0], $bounds));
            $facebook['age_max'] = max(array_map(fn ($b) => $b[1] ?? 65, $bounds));
        }
        if (! empty($data['gender'])) {
            $facebook['genders'] = array_values(array_intersect($data['gender'], self::FB_GENDERS));
        }
        if (! empty($data['location'])) {
            $facebook['locations'] = $data['location'];
        }

        $linkedin = [];
        if ($type === 'b2b') {
            foreach (['job_titles' => 'job_titles', 'industries' => 'industries'] as $from => $to) {
                if (! empty($data[$from])) {
                    $linkedin[$to] = $data[$from];
                }
            }
            $linkedin['seniorities'] = self::mapList($data['seniority'] ?? [], self::SENIORITY_MAP, self::LI_SENIORITIES);
            $linkedin['company_sizes'] = self::mapList($data['company_size'] ?? [], self::SIZE_MAP, self::LI_COMPANY_SIZES);
            $linkedin = array_filter($linkedin);
        }

        return array_filter(['facebook' => $facebook, 'linkedin' => $linkedin]);
    }

    public static function clean(array $input): array
    {
        $fb = (array) ($input['facebook'] ?? []);
        $li = (array) ($input['linkedin'] ?? []);
        $min = isset($fb['age_min']) && is_numeric($fb['age_min']) ? max(13, min(65, (int) $fb['age_min'])) : null;
        $max = isset($fb['age_max']) && is_numeric($fb['age_max']) ? max(13, min(65, (int) $fb['age_max'])) : null;
        if ($min && $max && $min > $max) {
            [$min, $max] = [$max, $min];
        }
        $text = fn ($v) => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, 500) : null;

        return array_filter([
            'facebook' => array_filter([
                'age_min' => $min,
                'age_max' => $max,
                'genders' => array_values(array_intersect((array) ($fb['genders'] ?? []), self::FB_GENDERS)),
                'locations' => $text($fb['locations'] ?? null),
                'interests' => $text($fb['interests'] ?? null),
            ]),
            'linkedin' => array_filter([
                'job_titles' => $text($li['job_titles'] ?? null),
                'industries' => $text($li['industries'] ?? null),
                'seniorities' => array_values(array_intersect((array) ($li['seniorities'] ?? []), self::LI_SENIORITIES)),
                'company_sizes' => array_values(array_intersect((array) ($li['company_sizes'] ?? []), self::LI_COMPANY_SIZES)),
            ]),
        ]);
    }

    private static function mapList(array $values, array $map, array $order): array
    {
        $out = [];
        foreach ($values as $v) {
            array_push($out, ...($map[$v] ?? []));
        }

        return array_values(array_intersect($order, $out));
    }
}
