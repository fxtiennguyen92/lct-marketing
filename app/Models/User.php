<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'password', 'role', 'palette', 'is_active', 'current_company_id', 'last_login_at',
        'must_change_password', 'credentials_sent_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'credentials_sent_at' => 'datetime',
        ];
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class);
    }

    public function currentCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'current_company_id');
    }

    // Đã bỏ: 'a' (Graphite và Cobalt), 'b' (Ink và Vermilion). Tài khoản còn lưu hai giá trị này tự về mặc định.
    public const PALETTES = ['c', 'd', 'e', 'f', 'g', 'h', 'i', 'j'];

    public const DEFAULT_PALETTE = 'h';

    /** Bảng màu hiển thị: chỉ người dùng thường mới có lựa chọn được lưu. */
    public function paletteChoice(): string
    {
        return ! $this->isStaff() && in_array($this->palette, self::PALETTES, true) ? $this->palette : self::DEFAULT_PALETTE;
    }

    public function isStaff(): bool
    {
        return $this->role->isStaff();
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    /** Công ty mà user được xem. Admin/manager xem tất cả. */
    public function accessibleCompanies()
    {
        return $this->isStaff()
            ? Company::query()->where('is_active', true)->orderBy('name')
            : $this->companies()->where('is_active', true)->orderBy('name');
    }

    public function canAccessCompany(Company $company): bool
    {
        if (! $company->is_active) {
            return false;
        }

        return $this->isStaff() || $this->companies()->whereKey($company->id)->exists();
    }

    /** Chưa đăng nhập lần nào → được gửi lại email thông tin đăng nhập. */
    public function hasNeverLoggedIn(): bool
    {
        return $this->last_login_at === null;
    }

    /** Mật khẩu tạm dễ đọc (bỏ các ký tự dễ nhầm như 0/O, 1/l/I), dùng khi tạo tài khoản hoặc gửi lại thông tin. */
    public static function generatePassword(int $length = 12): string
    {
        $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $password = '';
            for ($i = 0; $i < $length; $i++) {
                $password .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while (! preg_match('/[a-z]/', $password) || ! preg_match('/[A-Z]/', $password) || ! preg_match('/\d/', $password));

        return $password;
    }
}
