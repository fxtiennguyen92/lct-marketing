<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('website')->nullable();
            $table->string('logo_path')->nullable();
            // Từ khóa thương hiệu, dùng để tách truy vấn GSC thương hiệu / không thương hiệu
            $table->json('brand_keywords')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('company_user', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['company_id', 'user_id']);
        });

        // Một lần đăng nhập OAuth (Google hoặc Meta) của một công ty.
        // Một connection Google dùng chung cho GA4 và Search Console.
        Schema::create('connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // google | facebook
            $table->string('account_name')->nullable();
            $table->string('account_id')->nullable();
            $table->text('access_token');      // encrypted cast
            $table->text('refresh_token')->nullable(); // encrypted cast
            $table->timestamp('expires_at')->nullable();
            $table->json('scopes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'provider']);
        });

        // Một nguồn dữ liệu cụ thể: property GA4, site GSC, Page Facebook, tài khoản Instagram.
        Schema::create('data_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connection_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 20); // ga4 | gsc | facebook | instagram
            $table->string('external_id')->nullable();
            $table->string('name')->nullable();
            $table->text('page_token')->nullable(); // Page access token (Meta), encrypted cast
            $table->string('status', 20)->default('pending'); // pending | connected | needs_auth | error | unavailable
            $table->text('last_error')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_sources');
        Schema::dropIfExists('connections');
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('companies');
    }
};
