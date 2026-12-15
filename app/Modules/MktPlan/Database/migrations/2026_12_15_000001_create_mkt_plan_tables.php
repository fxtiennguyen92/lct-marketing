<?php

use App\Modules\MktPlan\Support\Pricing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module Plan Marketing, giai đoạn 1: brief + persona của công ty, bảng đơn giá sản xuất và benchmark quảng cáo.
 * Kế hoạch: Project "Mkt" → claude/mkt-plan.md
 */
return new class extends Migration
{
    public function up(): void
    {
        // Brief: mỗi công ty một bản
        Schema::create('mkt_briefs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('business_type', 3)->default('b2c');   // b2b | b2c
            $table->json('channels')->nullable();                  // ['facebook', 'linkedin', 'blog']
            $table->string('website_url')->nullable();
            $table->string('facebook_url')->nullable();
            $table->string('linkedin_url')->nullable();
            $table->string('blog_url')->nullable();
            // Doanh nghiệp
            $table->string('industry')->nullable();
            $table->text('products')->nullable();
            $table->text('usp')->nullable();
            $table->string('region')->nullable();
            $table->text('seasons')->nullable();
            $table->text('offers')->nullable();
            $table->string('primary_cta', 30)->nullable();
            $table->json('capacity')->nullable();                  // ['photo', 'design', 'video', 'writer', 'expert']
            // Định hướng nội dung
            $table->json('voice')->nullable();                     // {formal: 1-5, expert: 1-5, playful: 1-5, concise: 1-5, pronoun: string}
            $table->json('pillars')->nullable();                   // [{name, description}]
            $table->text('dos')->nullable();
            $table->text('donts')->nullable();
            $table->text('banned_words')->nullable();
            $table->text('sample_links')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Persona: 1–3 cho mỗi brief; trường thay đổi theo B2B/B2C nên lưu json (xem Support/PersonaFields.php)
        Schema::create('mkt_personas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brief_id')->constrained('mkt_briefs')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_primary')->default(false);
            $table->json('data')->nullable();
            $table->json('targeting')->nullable();                 // {facebook: {...}, linkedin: {...}}
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        // Đơn giá sản xuất nội dung (VND), có giá thấp – cao. Agency chưa có bảng giá: tạo sẵn các dòng, để trống giá
        Schema::create('mkt_rate_cards', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('unit', 40);
            $table->unsignedBigInteger('price_low')->nullable();
            $table->unsignedBigInteger('price_high')->nullable();
            $table->text('note')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        // Benchmark quảng cáo (VND, CTR theo %), theo kênh × mục tiêu; industry rỗng = áp dụng chung mọi ngành
        Schema::create('mkt_ad_benchmarks', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);                         // facebook | linkedin
            $table->string('objective', 20);                       // awareness | engagement | traffic | leads
            $table->string('industry')->default('');
            foreach (['cpm', 'cpc', 'cpl'] as $metric) {
                foreach (['low', 'mid', 'high'] as $level) {
                    $table->unsignedBigInteger("{$metric}_{$level}")->nullable();
                }
            }
            $table->decimal('ctr', 5, 2)->nullable();
            $table->string('source')->nullable();
            $table->date('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['channel', 'objective', 'industry']);
        });

        $now = now();
        DB::table('mkt_rate_cards')->insert(array_map(
            fn (array $row, int $i) => $row + ['sort' => $i, 'created_at' => $now, 'updated_at' => $now],
            Pricing::DEFAULT_RATE_CARD,
            array_keys(Pricing::DEFAULT_RATE_CARD),
        ));
        $rows = [];
        foreach (array_keys(Pricing::CHANNELS) as $channel) {
            foreach (array_keys(Pricing::OBJECTIVES) as $objective) {
                $rows[] = ['channel' => $channel, 'objective' => $objective, 'industry' => '', 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('mkt_ad_benchmarks')->insert($rows);
    }

    public function down(): void
    {
        foreach (['mkt_ad_benchmarks', 'mkt_rate_cards', 'mkt_personas', 'mkt_briefs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
