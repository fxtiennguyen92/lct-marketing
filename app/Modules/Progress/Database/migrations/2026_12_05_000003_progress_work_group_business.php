<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cột Nhóm việc và Nghiệp vụ trong file tiến độ (nằm sau cột Kênh). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('progress_tasks', function (Blueprint $table) {
            $table->string('work_group')->nullable()->after('channel');
            $table->string('business')->nullable()->after('work_group');
            $table->index(['company_id', 'business']);
            $table->index(['company_id', 'work_group']);
        });
    }

    public function down(): void
    {
        Schema::table('progress_tasks', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'business']);
            $table->dropIndex(['company_id', 'work_group']);
            $table->dropColumn(['work_group', 'business']);
        });
    }
};
