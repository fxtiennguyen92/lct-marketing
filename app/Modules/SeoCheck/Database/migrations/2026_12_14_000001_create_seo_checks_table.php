<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_checks', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->text('url');
            $table->char('url_hash', 64)->index();
            $table->string('host');
            $table->string('mode', 16)->default('site');
            $table->string('status', 16)->default('pending');
            $table->json('steps');
            $table->json('results')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->char('ip_hash', 64)->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_checks');
    }
};
