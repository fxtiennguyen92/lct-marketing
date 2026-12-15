<?php

namespace App\Modules\MktPlan\Support;

/**
 * Các trường của persona, rẽ nhánh theo B2C / B2B (theo khung buyer persona: họ là ai, vấn đề, mong muốn,
 * rào cản, hành trình tìm hiểu, thời điểm mua). Phần lớn là chọn nhanh (chips/select), chỉ vài ô gõ chữ.
 *
 * type: text | textarea | chips (chọn nhiều) | select (chọn một)
 * core: bắt buộc để tính brief "đủ thông tin"
 */
class PersonaFields
{
    public static function groups(string $type): array
    {
        return $type === 'b2b' ? self::b2b() : self::b2c();
    }

    /** @return array<string, array> key => định nghĩa trường */
    public static function flat(string $type): array
    {
        $fields = [];
        foreach (self::groups($type) as $group) {
            $fields += $group['fields'];
        }

        return $fields;
    }

    public static function coreKeys(string $type): array
    {
        return array_keys(array_filter(self::flat($type), fn ($f) => $f['core'] ?? false));
    }

    /** Làm sạch dữ liệu gửi lên theo định nghĩa trường (bỏ khoá lạ, lọc lựa chọn không hợp lệ). */
    public static function clean(string $type, array $input): array
    {
        $out = [];
        foreach (self::flat($type) as $key => $f) {
            $value = $input[$key] ?? null;
            if ($f['type'] === 'chips') {
                $value = array_values(array_intersect((array) $value, $f['options']));
                if ($value) {
                    $out[$key] = $value;
                }
            } elseif ($f['type'] === 'select') {
                if (is_string($value) && in_array($value, $f['options'], true)) {
                    $out[$key] = $value;
                }
            } elseif (is_string($value) && trim($value) !== '') {
                $out[$key] = mb_substr(trim($value), 0, $f['type'] === 'textarea' ? 2000 : 255);
            }
        }

        return $out;
    }

    private static function b2c(): array
    {
        return [
            ['title' => 'Họ là ai', 'fields' => [
                'age_range' => ['label' => 'Độ tuổi', 'type' => 'chips', 'options' => ['18–24', '25–34', '35–44', '45–54', '55+'], 'core' => true],
                'gender' => ['label' => 'Giới tính', 'type' => 'chips', 'options' => ['Nữ', 'Nam']],
                'location' => ['label' => 'Khu vực', 'type' => 'text', 'placeholder' => 'VD: TP.HCM, Hà Nội, các tỉnh miền Tây', 'core' => true],
                'income' => ['label' => 'Thu nhập/tháng', 'type' => 'select', 'options' => ['Dưới 10 triệu', '10–20 triệu', '20–40 triệu', 'Trên 40 triệu']],
                'occupation' => ['label' => 'Nghề nghiệp, hoàn cảnh', 'type' => 'text', 'placeholder' => 'VD: nhân viên văn phòng, mẹ có con nhỏ'],
            ]],
            ['title' => 'Vấn đề và mong muốn', 'fields' => [
                'pains' => ['label' => 'Nỗi đau chính', 'type' => 'textarea', 'placeholder' => 'Mỗi dòng một ý, tối đa 3 ý', 'core' => true],
                'goals' => ['label' => 'Kết quả họ muốn có', 'type' => 'textarea', 'placeholder' => 'Mỗi dòng một ý', 'core' => true],
            ]],
            ['title' => 'Rào cản', 'fields' => [
                'objections' => ['label' => 'Lý do còn chần chừ', 'type' => 'textarea', 'placeholder' => 'VD: sợ giá cao, chưa tin chất lượng, chưa cần ngay'],
            ]],
            ['title' => 'Hành trình', 'fields' => [
                'channels' => ['label' => 'Kênh hay dùng', 'type' => 'chips', 'options' => ['Facebook', 'Zalo', 'TikTok', 'YouTube', 'Instagram', 'Google', 'LinkedIn']],
                'online_time' => ['label' => 'Lúc hay lướt mạng', 'type' => 'chips', 'options' => ['Sáng sớm', 'Giờ trưa', 'Chiều', 'Tối', 'Khuya']],
            ]],
            ['title' => 'Lúc mua', 'fields' => [
                'triggers' => ['label' => 'Dịp, mùa, sự kiện khiến họ mua', 'type' => 'textarea', 'placeholder' => 'VD: Tết, đầu năm học, khi có con nhỏ'],
            ]],
        ];
    }

    private static function b2b(): array
    {
        return [
            ['title' => 'Họ là ai', 'fields' => [
                'industries' => ['label' => 'Ngành của công ty khách', 'type' => 'text', 'placeholder' => 'VD: sản xuất, logistics, bán lẻ', 'core' => true],
                'company_size' => ['label' => 'Quy mô công ty (nhân sự)', 'type' => 'chips', 'options' => ['1–10', '11–50', '51–200', '201–1.000', 'Trên 1.000'], 'core' => true],
                'job_titles' => ['label' => 'Chức danh', 'type' => 'text', 'placeholder' => 'VD: Giám đốc vận hành, Trưởng phòng mua hàng', 'core' => true],
                'seniority' => ['label' => 'Cấp bậc', 'type' => 'chips', 'options' => ['Nhân viên', 'Trưởng nhóm', 'Quản lý', 'Giám đốc', 'C-level / Chủ doanh nghiệp']],
                'buying_role' => ['label' => 'Vai trò khi mua', 'type' => 'chips', 'options' => ['Người dùng', 'Người đề xuất', 'Người duyệt chi']],
            ]],
            ['title' => 'Vấn đề và mong muốn', 'fields' => [
                'business_problem' => ['label' => 'Vấn đề kinh doanh cần giải quyết', 'type' => 'textarea', 'placeholder' => 'Mỗi dòng một ý', 'core' => true],
                'kpis' => ['label' => 'KPI họ chịu trách nhiệm', 'type' => 'textarea', 'placeholder' => 'VD: giảm chi phí vận hành, tăng doanh số kênh B2B'],
            ]],
            ['title' => 'Rào cản', 'fields' => [
                'objections' => ['label' => 'Rào cản khi duyệt mua, ai có thể phản đối', 'type' => 'textarea', 'placeholder' => 'VD: ngân sách đã chốt từ đầu năm, IT lo ngại bảo mật'],
            ]],
            ['title' => 'Hành trình', 'fields' => [
                'info_sources' => ['label' => 'Tìm thông tin ở đâu', 'type' => 'chips', 'options' => ['LinkedIn', 'Google', 'Hội thảo, sự kiện', 'Đồng nghiệp giới thiệu', 'Báo ngành', 'Group Facebook', 'YouTube']],
                'buying_cycle' => ['label' => 'Chu kỳ mua', 'type' => 'select', 'options' => ['Dưới 1 tháng', '1–3 tháng', '3–6 tháng', 'Trên 6 tháng']],
            ]],
            ['title' => 'Lúc mua', 'fields' => [
                'triggers' => ['label' => 'Thời điểm có ngân sách, sự kiện ngành', 'type' => 'textarea', 'placeholder' => 'VD: lập ngân sách quý 4, triển lãm ngành tháng 6'],
            ]],
        ];
    }
}
