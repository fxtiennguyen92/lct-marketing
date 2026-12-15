<?php

namespace App\Modules\MktPlan\Support;

/** Các lựa chọn có sẵn trong form brief (để Quản lý chọn nhanh thay vì gõ). */
class BriefOptions
{
    public const BUSINESS_TYPES = [
        'b2c' => ['label' => 'B2C', 'hint' => 'Bán cho người tiêu dùng cá nhân'],
        'b2b' => ['label' => 'B2B', 'hint' => 'Bán cho doanh nghiệp, tổ chức'],
    ];

    public const CHANNELS = [
        'facebook' => ['label' => 'Facebook', 'icon' => 'ti-brand-facebook'],
        'linkedin' => ['label' => 'LinkedIn (trang công ty)', 'icon' => 'ti-brand-linkedin'],
        'blog' => ['label' => 'Blog', 'icon' => 'ti-article'],
    ];

    public const CTAS = [
        'message' => 'Nhắn tin',
        'call' => 'Gọi điện',
        'form' => 'Điền form',
        'buy' => 'Mua online',
        'visit' => 'Đến cửa hàng',
        'book' => 'Đặt lịch / đặt chỗ',
        'demo' => 'Đăng ký tư vấn / demo',
        'download' => 'Tải tài liệu',
    ];

    public const CAPACITY = [
        'writer' => 'Có người viết nội dung',
        'design' => 'Có người thiết kế',
        'photo' => 'Chụp ảnh sản phẩm/dịch vụ được',
        'video' => 'Quay dựng video ngắn được',
        'expert' => 'Có chuyên gia cho nội dung chuyên môn',
    ];

    /** Thanh trượt giọng thương hiệu: 1 = bên trái, 5 = bên phải. */
    public const VOICE_AXES = [
        'formal' => ['Trang trọng', 'Thân mật'],
        'expert' => ['Chuyên gia', 'Gần gũi'],
        'playful' => ['Nghiêm túc', 'Vui vẻ'],
        'concise' => ['Ngắn gọn', 'Chi tiết'],
    ];

    public const PRONOUNS = ['Chúng tôi – Quý khách', 'Chúng tôi – Bạn', 'Mình – Bạn', 'Tên thương hiệu – Bạn'];

    public const MAX_PILLARS = 5;

    public const MAX_PERSONAS = 3;
}
