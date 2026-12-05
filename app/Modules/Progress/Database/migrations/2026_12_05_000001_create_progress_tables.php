<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Google Sheet tiến độ của công ty (mỗi công ty một file)
        Schema::create('progress_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->string('spreadsheet_id', 120);
            $table->string('title')->nullable();
            $table->boolean('auto_sync')->default(true);
            $table->unsignedSmallInteger('default_year')->nullable(); // năm dùng cho ngày ghi thiếu năm (vd "05/12")
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_imported_at')->nullable();
            $table->json('last_import_summary')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        // Mẫu cột: các sheet có cùng dòng tiêu đề dùng chung một cách ánh xạ
        Schema::create('progress_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('progress_sources')->cascadeOnDelete();
            $table->string('signature', 64);
            $table->json('labels');               // tiêu đề cột, tính từ cột STT
            $table->json('mapping');              // trường → vị trí cột (tính từ cột STT) hoặc null
            $table->json('notes')->nullable();    // ghi chú khi tự ánh xạ (vd mẫu cũ chỉ có 1 bộ Start/Deadline/KPIs)
            $table->boolean('confirmed')->default(false);
            $table->timestamps();
            $table->unique(['source_id', 'signature']);
        });

        Schema::create('progress_sheets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_id')->constrained('progress_sources')->cascadeOnDelete();
            $table->unsignedBigInteger('gid')->nullable();
            $table->string('title');
            $table->boolean('included')->default(true);
            $table->string('status', 20)->default('ok');      // ok | no_header
            $table->unsignedInteger('header_row')->nullable(); // 1-based
            $table->unsignedInteger('header_col')->nullable(); // 1-based (cột chứa STT)
            $table->unsignedInteger('data_start_row')->nullable();
            $table->boolean('two_row_header')->default(false);
            $table->boolean('outside_default_range')->default(false); // STT không nằm trong A1:C5
            $table->string('signature', 64)->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('warning_count')->default(0);
            $table->timestamps();
            $table->unique(['source_id', 'title']);
        });

        Schema::create('progress_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->constrained('progress_sources')->cascadeOnDelete();
            $table->foreignId('sheet_id')->nullable()->constrained('progress_sheets')->nullOnDelete();
            $table->string('sheet_title');
            $table->unsignedInteger('row_number');
            $table->string('group_name')->nullable();
            $table->string('stt', 30)->nullable();
            $table->string('channel')->nullable();
            $table->text('task')->nullable();
            $table->string('priority', 60)->nullable();
            // Dự kiến
            $table->date('plan_start')->nullable();
            $table->date('plan_end')->nullable();
            $table->decimal('plan_kpi', 18, 2)->nullable();
            $table->string('plan_kpi_text')->nullable();
            // Thực tế
            $table->date('actual_start')->nullable();
            $table->date('actual_end')->nullable();
            $table->decimal('actual_kpi', 18, 2)->nullable();
            $table->string('actual_kpi_text')->nullable();
            // Tính toán
            $table->decimal('kpi_percent', 8, 2)->nullable();         // cột % KPIs trong file
            $table->decimal('completion_percent', 8, 2)->nullable();  // % hoàn thành dùng cho báo cáo
            $table->integer('start_delay_days')->nullable();          // thực tế bắt đầu − dự kiến bắt đầu
            $table->integer('end_delay_days')->nullable();            // thực tế kết thúc − deadline dự kiến
            $table->string('status', 20);                             // not_started | in_progress | done
            $table->json('warnings')->nullable();
            $table->timestamp('imported_at');
            $table->timestamps();
            $table->index(['company_id', 'channel']);
            $table->index(['company_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_tasks');
        Schema::dropIfExists('progress_sheets');
        Schema::dropIfExists('progress_mappings');
        Schema::dropIfExists('progress_sources');
    }
};
