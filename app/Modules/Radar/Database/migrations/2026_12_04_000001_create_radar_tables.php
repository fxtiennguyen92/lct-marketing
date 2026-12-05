<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Module bật theo từng công ty (dùng chung cho các module sau này)
        Schema::create('company_modules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('module', 40);
            $table->json('settings')->nullable();
            $table->foreignId('enabled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'module']);
        });

        // Template ngành: dùng chung cho mọi công ty cùng ngành
        Schema::create('radar_industries', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('seasonal_events')->nullable();   // [{name, month, day, lead_days}]
            $table->json('banned_terms')->nullable();      // từ cấm theo luật quảng cáo của ngành
            $table->json('content_formats')->nullable();   // định dạng nội dung hợp ngành
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Hồ sơ doanh nghiệp cho Radar
        Schema::create('radar_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('industry_id')->nullable()->constrained('radar_industries')->nullOnDelete();
            $table->string('niche')->nullable();
            $table->text('products')->nullable();
            $table->text('usp')->nullable();
            $table->text('audience')->nullable();
            $table->string('region')->nullable();
            $table->string('brand_voice')->nullable();
            $table->text('production_capacity')->nullable();
            $table->json('forbidden_topics')->nullable();
            $table->json('channels')->nullable();
            $table->timestamps();
        });

        Schema::create('radar_competitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('facebook_page')->nullable();
            $table->string('tiktok_handle')->nullable();
            $table->string('website')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Nguồn 3 tầng: company_id và industry_id đều trống = hệ thống
        Schema::create('radar_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('industry_id')->nullable()->constrained('radar_industries')->cascadeOnDelete();
            $table->string('type', 30);
            $table->string('value', 500);
            $table->string('label')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['type', 'is_active']);
        });

        Schema::create('radar_runs', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('trigger', 20)->default('schedule'); // schedule | manual | command
            $table->string('host')->nullable();
            $table->string('status', 20)->default('running');   // running | success | partial | failed
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->json('summary')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('radar_run_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('radar_runs')->cascadeOnDelete();
            $table->string('step', 60);
            $table->string('status', 20);
            $table->unsignedInteger('records')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error')->nullable();
            $table->json('meta')->nullable();
            $table->unique(['run_id', 'step']);
        });

        // Dữ liệu thô: mọi nguồn dùng chung một bảng, nội dung gốc nằm trong payload
        Schema::create('radar_raw_items', function (Blueprint $table) {
            $table->id();
            $table->string('source', 40);
            $table->string('kind', 40);
            $table->string('external_key', 191);
            $table->date('collected_date');
            $table->timestamp('collected_at');
            $table->foreignId('industry_id')->nullable()->constrained('radar_industries')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title', 500)->nullable();
            $table->double('metric')->nullable();
            $table->json('payload');
            $table->foreignId('run_id')->nullable()->constrained('radar_runs')->nullOnDelete();
            $table->timestamps();
            $table->unique(['source', 'kind', 'external_key', 'collected_date'], 'radar_raw_unique');
            $table->index(['source', 'kind', 'collected_date']);
        });

        Schema::create('radar_trends', function (Blueprint $table) {
            $table->id();
            $table->string('key', 191)->unique();
            $table->string('label');
            $table->string('kind', 30);                 // hashtag | song | query | topic
            $table->foreignId('industry_id')->nullable()->constrained('radar_industries')->nullOnDelete();
            $table->string('topic')->nullable();        // nhóm chủ đề sau khi gom
            $table->json('sources')->nullable();
            $table->double('velocity')->nullable();
            $table->string('stage', 20)->nullable();    // emerging | rising | peak | declining | stable
            $table->double('latest_value')->nullable();
            $table->date('post_before')->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->json('meta')->nullable();
            $table->boolean('is_hidden')->default(false);
            $table->boolean('is_pinned')->default(false);
            $table->text('admin_note')->nullable();
            $table->timestamps();
            $table->index(['industry_id', 'stage']);
        });

        Schema::create('radar_trend_points', function (Blueprint $table) {
            $table->foreignId('trend_id')->constrained('radar_trends')->cascadeOnDelete();
            $table->date('date');
            $table->double('value');
            $table->primary(['trend_id', 'date']);
        });

        Schema::create('radar_trend_items', function (Blueprint $table) {
            $table->foreignId('trend_id')->constrained('radar_trends')->cascadeOnDelete();
            $table->foreignId('raw_item_id')->constrained('radar_raw_items')->cascadeOnDelete();
            $table->primary(['trend_id', 'raw_item_id']);
        });

        Schema::create('radar_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trend_id')->constrained('radar_trends')->cascadeOnDelete();
            $table->boolean('rule_pass')->default(true);
            $table->string('rule_note')->nullable();
            $table->double('similarity')->nullable();
            $table->double('base_score')->nullable();
            $table->double('ai_score')->nullable();
            $table->text('ai_reason')->nullable();
            $table->string('ai_risk')->nullable();
            $table->double('final_score')->nullable();
            $table->string('status', 20)->default('new');  // new | used | skipped | irrelevant
            $table->foreignId('feedback_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('feedback_at')->nullable();
            $table->foreignId('run_id')->nullable()->constrained('radar_runs')->nullOnDelete();
            $table->timestamp('scored_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'trend_id']);
        });

        Schema::create('radar_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->text('summary')->nullable();
            $table->json('pillars')->nullable();
            $table->json('items')->nullable();         // [{date, channel, pillar, title, type: fixed|trend_slot, notes}]
            $table->foreignId('run_id')->nullable()->constrained('radar_runs')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'month']);
        });

        Schema::create('radar_ideas', function (Blueprint $table) {
            $table->id();
            $table->string('external_key', 191)->nullable()->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('trend_id')->nullable()->constrained('radar_trends')->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('radar_plans')->nullOnDelete();
            $table->string('title');
            $table->string('format')->nullable();
            $table->string('channel')->nullable();
            $table->text('hook')->nullable();
            $table->text('script')->nullable();
            $table->text('caption')->nullable();
            $table->json('hashtags')->nullable();
            $table->date('post_before')->nullable();
            $table->string('status', 20)->default('draft'); // draft | used | skipped
            $table->string('origin', 20)->default('radar'); // radar | web
            $table->foreignId('run_id')->nullable()->constrained('radar_runs')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'created_at']);
        });

        Schema::create('radar_ai_calls', function (Blueprint $table) {
            $table->id();
            $table->string('external_key', 191)->nullable()->unique();
            $table->foreignId('run_id')->nullable()->constrained('radar_runs')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->string('origin', 20)->default('radar'); // radar | web
            $table->string('purpose', 40);
            $table->string('model', 80);
            $table->boolean('batch')->default(false);
            $table->longText('prompt')->nullable();
            $table->longText('response')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('cache_read_tokens')->default(0);
            $table->unsignedInteger('cache_write_tokens')->default(0);
            $table->decimal('cost_usd', 10, 5)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('status', 20)->default('ok');
            $table->text('error')->nullable();
            $table->timestamp('called_at');
            $table->timestamps();
            $table->index(['called_at']);
        });

        // Lệnh từ web cho radar (chế độ lắng nghe)
        Schema::create('radar_commands', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);               // run_all | collect | pipeline | plans
            $table->json('params')->nullable();
            $table->string('status', 20)->default('pending'); // pending | claimed | done | failed
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('result')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach ([
            'radar_commands', 'radar_ai_calls', 'radar_ideas', 'radar_plans', 'radar_scores', 'radar_trend_items',
            'radar_trend_points', 'radar_trends', 'radar_raw_items', 'radar_run_steps', 'radar_runs', 'radar_sources',
            'radar_competitors', 'radar_profiles', 'radar_industries', 'company_modules',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
