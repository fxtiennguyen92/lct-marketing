<?php

namespace App\Modules\MktPlan\Support;

/**
 * Danh mục cho bảng đơn giá sản xuất và benchmark quảng cáo.
 * Mọi con số chi phí do code tính từ hai bảng này; AI không tự đưa ra số.
 */
class Pricing
{
    public const CHANNELS = [
        'facebook' => 'Facebook',
        'linkedin' => 'LinkedIn',
    ];

    public const OBJECTIVES = [
        'awareness' => 'Nhận biết',
        'engagement' => 'Tương tác',
        'traffic' => 'Lưu lượng (click)',
        'leads' => 'Khách tiềm năng (lead)',
    ];

    /** Các hạng mục sản xuất tạo sẵn (giá để trống, admin nhập). */
    public const DEFAULT_RATE_CARD = [
        ['code' => 'fb_image', 'name' => 'Bài Facebook ảnh đơn', 'unit' => 'bài', 'note' => 'Viết nội dung + 1 ảnh thiết kế'],
        ['code' => 'fb_carousel', 'name' => 'Bài Facebook carousel', 'unit' => 'bài', 'note' => 'Viết nội dung + 3–5 ảnh'],
        ['code' => 'fb_video', 'name' => 'Video ngắn (Reels)', 'unit' => 'video', 'note' => 'Kịch bản, quay, dựng, dưới 60 giây'],
        ['code' => 'li_post', 'name' => 'Bài LinkedIn trang công ty', 'unit' => 'bài', 'note' => 'Viết nội dung + 1 ảnh hoặc tài liệu'],
        ['code' => 'blog_post', 'name' => 'Bài blog', 'unit' => 'bài', 'note' => 'Khoảng 1.500 chữ, chuẩn SEO, kèm ảnh minh hoạ'],
        ['code' => 'design_extra', 'name' => 'Thiết kế ảnh thêm', 'unit' => 'ảnh', 'note' => null],
        ['code' => 'channel_mgmt', 'name' => 'Phí quản lý kênh', 'unit' => 'kênh/tháng', 'note' => 'Đăng bài, trả lời bình luận, báo cáo'],
    ];
}
