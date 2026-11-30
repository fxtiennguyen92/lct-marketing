<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * php artisan db:seed --force
 * Tạo 1 tài khoản admin (ADMIN_EMAIL) và "Công ty Demo" kèm dữ liệu mẫu.
 * Chạy lại an toàn: không đổi mật khẩu admin đã có, chỉ làm mới dữ liệu mẫu của Công ty Demo.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([AdminSeeder::class, DemoSeeder::class, DemoFacebookVideoSeeder::class]);
    }
}
