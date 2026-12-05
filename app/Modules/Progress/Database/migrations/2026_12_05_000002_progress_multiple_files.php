<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Một công ty kết nối được nhiều file (vd file quý 1, file quý 2): nhập file nào chỉ thay dữ liệu của file đó.
 * - Bỏ tự đồng bộ mỗi sáng (sẽ có nút cập nhật).
 * - Bỏ cột % KPIs đọc từ file: % hoàn thành luôn tự tính = KPI thực tế / KPI dự kiến.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('progress_sources', function (Blueprint $table) {
            $table->index('company_id'); // giữ chỉ mục cho khoá ngoại trước khi bỏ unique
        });
        Schema::table('progress_sources', function (Blueprint $table) {
            $table->dropUnique(['company_id']);
            $table->dropColumn('auto_sync');
        });
        Schema::table('progress_tasks', function (Blueprint $table) {
            $table->dropColumn('kpi_percent');
        });
    }

    public function down(): void
    {
        Schema::table('progress_tasks', function (Blueprint $table) {
            $table->decimal('kpi_percent', 8, 2)->nullable();
        });
        Schema::table('progress_sources', function (Blueprint $table) {
            $table->boolean('auto_sync')->default(true);
            $table->unique('company_id');
        });
    }
};
