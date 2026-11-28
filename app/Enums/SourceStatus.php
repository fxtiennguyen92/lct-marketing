<?php

namespace App\Enums;

enum SourceStatus: string
{
    case Pending = 'pending';
    case Connected = 'connected';
    case NeedsAuth = 'needs_auth';
    case Error = 'error';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Chưa chọn tài khoản',
            self::Connected => 'Đã kết nối',
            self::NeedsAuth => 'Cần đăng nhập lại',
            self::Error => 'Lỗi',
            self::Unavailable => 'Không khả dụng',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Connected => 'success',
            self::Pending => 'neutral',
            self::NeedsAuth, self::Unavailable => 'warning',
            self::Error => 'danger',
        };
    }
}
