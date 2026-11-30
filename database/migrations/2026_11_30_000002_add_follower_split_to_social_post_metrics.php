<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('social_post_metrics_daily', function (Blueprint $table) {
            // Lượt xem của bài từ người đã theo dõi / chưa theo dõi Page (post_media_view, breakdown is_from_followers)
            $table->unsignedBigInteger('views_followers')->nullable()->after('views');
            $table->unsignedBigInteger('views_non_followers')->nullable()->after('views_followers');
        });
    }

    public function down(): void
    {
        Schema::table('social_post_metrics_daily', function (Blueprint $table) {
            $table->dropColumn(['views_followers', 'views_non_followers']);
        });
    }
};
