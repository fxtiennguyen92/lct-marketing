<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mỗi công ty có nhiều dashboard: dashboard tổng ("overview") và một dashboard cho mỗi kênh
 * (web, ads, facebook, instagram). Dashboard kênh được tạo khi mở lần đầu.
 *
 * Kèm theo: widget "Chỉ số chính" nay gom số liệu theo nguồn (mỗi nguồn một khối có tiêu đề) nên cần cao hơn;
 * widget đang cao dưới 5 được nâng lên 5 và các widget bên dưới dời xuống tương ứng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dashboards', function (Blueprint $table) {
            $table->string('channel', 32)->default('overview')->after('company_id');
            // Tạo chỉ mục mới (bắt đầu bằng company_id) trước khi gỡ chỉ mục cũ: khoá ngoại vẫn có chỉ mục để dùng
            $table->unique(['company_id', 'channel']);
        });
        Schema::table('dashboards', function (Blueprint $table) {
            $table->dropUnique(['company_id']);
        });

        foreach (DB::table('widgets')->where('type', 'kpi_overview')->where('h', '<', 5)->get() as $kpi) {
            DB::table('widgets')->where('dashboard_id', $kpi->dashboard_id)->where('id', '!=', $kpi->id)
                ->where('y', '>=', $kpi->y + $kpi->h)->increment('y', 5 - $kpi->h);
            DB::table('widgets')->where('id', $kpi->id)->update(['h' => 5]);
        }
    }

    public function down(): void
    {
        DB::table('dashboards')->where('channel', '!=', 'overview')->delete();
        Schema::table('dashboards', function (Blueprint $table) {
            $table->unique('company_id');
        });
        Schema::table('dashboards', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'channel']);
            $table->dropColumn('channel');
        });
    }
};
