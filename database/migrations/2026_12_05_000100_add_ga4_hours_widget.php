<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Thêm widget "Giờ truy cập hiệu quả" (GA4) vào cuối các dashboard đang có.
 * Dashboard tạo mới đã có sẵn trong bố cục mặc định.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (DB::table('dashboards')->pluck('id') as $id) {
            if (DB::table('widgets')->where('dashboard_id', $id)->where('type', 'ga4_hours')->exists()) {
                continue;
            }
            $bottom = (int) DB::table('widgets')->where('dashboard_id', $id)->selectRaw('MAX(y + h) as bottom')->value('bottom');
            DB::table('widgets')->insert([
                'dashboard_id' => $id, 'type' => 'ga4_hours', 'x' => 0, 'y' => $bottom, 'w' => 6, 'h' => 5,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('widgets')->where('type', 'ga4_hours')->delete();
    }
};
