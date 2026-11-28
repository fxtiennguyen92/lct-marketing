<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Tạo tài khoản quản trị đầu tiên từ ADMIN_EMAIL / ADMIN_PASSWORD trong .env.
     * Chạy lại an toàn: không ghi đè mật khẩu nếu tài khoản đã tồn tại.
     */
    public function run(): void
    {
        $email = env('ADMIN_EMAIL', 'licortech@gmail.com');
        $password = env('ADMIN_PASSWORD') ?: Str::password(16);

        $user = User::firstOrCreate(['email' => $email], [
            'name' => env('ADMIN_NAME', 'Admin'),
            'password' => $password,
            'role' => Role::Admin,
            'is_active' => true,
        ]);

        if ($user->wasRecentlyCreated && ! env('ADMIN_PASSWORD')) {
            $this->command?->warn("Đã tạo admin {$email} với mật khẩu ngẫu nhiên: {$password}");
        }
    }
}
