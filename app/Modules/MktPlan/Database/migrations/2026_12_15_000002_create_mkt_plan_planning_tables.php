<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plan Marketing giai đoạn 2–7: link brief cho khách, kế hoạch dài hạn, chiến dịch, lịch bài đăng + phiên bản,
 * góp ý của khách, nhật ký gọi AI.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mkt_brief_invites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brief_id')->constrained('mkt_briefs')->cascadeOnDelete();
            $table->string('token', 64)->unique();
            $table->timestamp('expires_at');
            $table->json('answers')->nullable();
            $table->string('respondent')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('merged_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('mkt_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('mode', 10)->default('direction');      // direction (định hướng) | kpi
            $table->string('budget_mode', 10)->default('estimate'); // fixed | estimate
            $table->unsignedBigInteger('monthly_budget')->nullable(); // VND, chế độ cố định
            $table->date('start_month');
            $table->unsignedTinyInteger('months')->default(6);
            $table->string('status', 20)->default('draft');        // draft | sent | changes | approved
            $table->unsignedSmallInteger('version')->default(1);
            $table->json('brief_snapshot')->nullable();
            $table->json('sections')->nullable();                  // SOSTAC: situation, objectives, strategy, tactics, actions, control
            $table->json('kpis')->nullable();                      // [{period, channel, metric, baseline, target}]
            $table->json('channel_roles')->nullable();             // {facebook: "...", linkedin: "...", blog: "..."}
            $table->json('generation')->nullable();                // trạng thái từng bước tạo bằng AI
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['company_id', 'status']);
        });

        Schema::create('mkt_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('mkt_plans')->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 10);                            // hero | hub | help
            $table->string('funnel', 10);                          // tofu | mofu | bofu
            $table->json('channels')->nullable();
            $table->date('start_date');
            $table->date('end_date');
            $table->text('objective')->nullable();
            $table->text('key_message')->nullable();
            $table->string('persona_name')->nullable();
            $table->text('description')->nullable();
            $table->json('kpis')->nullable();                      // [{metric, target}]
            $table->string('ad_objective', 20)->nullable();        // awareness | engagement | traffic | leads
            $table->unsignedBigInteger('ad_budget')->nullable();   // VND cho cả chiến dịch, Quản lý nhập
            $table->unsignedInteger('lead_target')->nullable();
            $table->string('review_status', 10)->default('pending'); // pending | approved | changes
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('mkt_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('mkt_plans')->cascadeOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained('mkt_campaigns')->nullOnDelete();
            $table->date('month');
            $table->string('channel', 20);                         // facebook | linkedin | blog
            $table->dateTime('publish_at');
            $table->string('format', 20);
            $table->string('funnel', 10);
            $table->string('mix', 10);                             // value | share | sell | reshare
            $table->string('pillar')->nullable();
            $table->string('framework', 10)->default('aida');      // aida | pas
            $table->string('title')->nullable();
            $table->longText('body')->nullable();
            $table->text('hashtags')->nullable();
            $table->string('cta')->nullable();
            $table->text('visual_brief')->nullable();
            $table->json('blog_meta')->nullable();                 // {keyword, outline, meta_title, meta_description}
            $table->string('review_status', 10)->default('pending');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['plan_id', 'month']);
        });

        Schema::create('mkt_post_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained('mkt_posts')->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->longText('body')->nullable();
            $table->text('hashtags')->nullable();
            $table->text('note')->nullable();
            $table->string('model')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('mkt_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('mkt_plans')->cascadeOnDelete();
            $table->string('target_type', 10);                     // plan | campaign | post
            $table->unsignedBigInteger('target_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_client')->default(false);
            $table->text('body');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['plan_id', 'target_type', 'target_id']);
        });

        Schema::create('mkt_ai_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('mkt_plans')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('purpose', 40);
            $table->string('model', 80);
            $table->longText('prompt')->nullable();
            $table->longText('response')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 10, 5)->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('status', 10)->default('ok');
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        foreach (['mkt_ai_calls', 'mkt_comments', 'mkt_post_versions', 'mkt_posts', 'mkt_campaigns', 'mkt_plans', 'mkt_brief_invites'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
