<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Bắt đổi mật khẩu ở lần đăng nhập tới (mật khẩu do quản trị viên đặt/tạo)
            $table->boolean('must_change_password')->default(false)->after('is_active');
            // Lần gần nhất gửi email thông tin đăng nhập
            $table->timestamp('credentials_sent_at')->nullable()->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['must_change_password', 'credentials_sent_at']);
        });
    }
};
