<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Số liệu theo ngày, dạng "hẹp": mỗi dòng là 1 metric của 1 ngày,
        // có thể kèm 1 chiều phân tích (kênh, thiết bị, trang đích...).
        // dimension = '' và dimension_value = '' nghĩa là tổng của ngày.
        Schema::create('metrics_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_source_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('metric', 64);
            $table->string('dimension', 64)->default('');
            $table->string('dimension_value', 512)->default('');
            $table->char('dimension_hash', 32)->default('');
            $table->decimal('value', 20, 4)->default(0);
            $table->boolean('is_final')->default(false);
            $table->timestamp('fetched_at')->nullable();

            $table->unique(['data_source_id', 'date', 'metric', 'dimension', 'dimension_hash'], 'metrics_daily_unique');
            $table->index(['data_source_id', 'metric', 'dimension', 'date'], 'metrics_daily_lookup');
        });

        Schema::create('gsc_queries_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_source_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('query', 512);
            $table->char('query_hash', 32);
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->decimal('ctr', 8, 6)->default(0);
            $table->decimal('position', 8, 2)->default(0);
            $table->boolean('is_final')->default(false);
            $table->timestamp('fetched_at')->nullable();

            $table->unique(['data_source_id', 'date', 'query_hash']);
            $table->index(['data_source_id', 'date']);
        });

        Schema::create('social_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_source_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('type', 40)->nullable();
            $table->text('message')->nullable();
            $table->string('permalink', 1024)->nullable();
            $table->string('thumbnail_url', 2048)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['data_source_id', 'external_id']);
            $table->index(['data_source_id', 'published_at']);
        });

        // Ảnh chụp chỉ số luỹ kế của từng bài theo ngày → vẽ được đường tăng trưởng của bài.
        Schema::create('social_post_metrics_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_post_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('reach')->default(0);
            $table->unsignedBigInteger('reactions')->default(0);
            $table->unsignedBigInteger('comments')->default(0);
            $table->unsignedBigInteger('shares')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('saves')->default(0);
            $table->timestamp('fetched_at')->nullable();

            $table->unique(['social_post_id', 'date']);
        });

        Schema::create('sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('data_source_id')->constrained()->cascadeOnDelete();
            $table->date('from_date');
            $table->date('to_date');
            $table->string('status', 20)->default('running'); // running | success | partial | failed
            $table->unsignedInteger('rows')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();

            $table->index(['data_source_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_runs');
        Schema::dropIfExists('social_post_metrics_daily');
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('gsc_queries_daily');
        Schema::dropIfExists('metrics_daily');
    }
};
