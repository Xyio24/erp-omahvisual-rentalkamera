<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kampanye marketing (iklan IG/TikTok, endorse, event, dll)
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('channel', 30);              // instagram_ads | tiktok_ads | endorse | event | whatsapp | offline | lainnya
            $table->string('objective')->nullable();    // tujuan: awareness, customer baru, reaktivasi, dll
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->decimal('budget', 18, 2)->default(0);
            $table->string('status', 20)->default('rencana'); // rencana | berjalan | selesai
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Kode promo / voucher yang dipakai di invoice sewa
        Schema::create('promos', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10)->default('percent'); // percent | nominal
            $table->decimal('value', 18, 2);
            $table->decimal('min_total', 18, 2)->default(0);
            $table->decimal('max_discount', 18, 2)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->unsignedInteger('quota')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->date('birth_date')->nullable()->after('address');
            $table->string('source', 30)->nullable()->after('segment'); // instagram | tiktok | google | teman | walk_in | ...
            $table->foreignId('campaign_id')->nullable()->after('source')->constrained()->nullOnDelete(); // akuisisi dari kampanye
            $table->string('tags')->nullable()->after('campaign_id');
        });

        Schema::table('rentals', function (Blueprint $table) {
            $table->foreignId('promo_id')->nullable()->after('discount')->constrained()->nullOnDelete();
            $table->decimal('promo_discount', 18, 2)->default(0)->after('promo_id'); // bagian dari kolom discount
        });

        // Program hampers / reward
        Schema::create('hamper_programs', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('occasion')->nullable();          // Lebaran, Natal & Tahun Baru, Anniversary, Milestone
            $table->date('send_date')->nullable();
            $table->unsignedInteger('min_rentals')->nullable(); // kriteria: min. jumlah sewa
            $table->decimal('min_spent', 18, 2)->nullable();   // kriteria: min. total belanja
            $table->date('count_from')->nullable();            // periode transaksi yang dihitung
            $table->date('count_to')->nullable();
            $table->json('segments')->nullable();              // kriteria: segmen RFM tertentu
            $table->decimal('budget_per_package', 18, 2)->default(0);
            $table->text('package_contents')->nullable();
            $table->string('status', 20)->default('rencana');  // rencana | berjalan | selesai
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('hamper_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hamper_program_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained();
            $table->string('status', 20)->default('calon');    // calon | disetujui | dikirim | diterima | batal
            $table->date('sent_at')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['hamper_program_id', 'customer_id']);
        });

        Schema::table('expenses', function (Blueprint $table) {
            $table->string('marketing_type', 20)->nullable()->after('vendor'); // iklan | endorse | hampers | konten | event | cetak | lainnya
            $table->foreignId('campaign_id')->nullable()->after('marketing_type')->constrained()->nullOnDelete();
            $table->foreignId('hamper_program_id')->nullable()->after('campaign_id')->constrained()->nullOnDelete();
        });

        // Kalender & performa konten
        Schema::create('contents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('platform', 20);   // instagram | tiktok | youtube | facebook | whatsapp | lainnya
            $table->string('format', 20);     // feed | carousel | reels | story | video | live
            $table->string('pillar', 20)->nullable(); // edukasi | promo | showcase | testimoni | bts | hiburan
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pic_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('planned_at');
            $table->date('published_at')->nullable();
            $table->string('status', 20)->default('ide'); // ide | produksi | terjadwal | terbit | batal
            $table->string('link')->nullable();
            $table->text('brief')->nullable();
            $table->unsignedInteger('reach')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('likes')->default(0);
            $table->unsignedInteger('comments')->default(0);
            $table->unsignedInteger('shares')->default(0);
            $table->unsignedInteger('saves')->default(0);
            $table->unsignedInteger('leads')->default(0); // DM / chat tanya sewa
            $table->timestamps();
            $table->index('planned_at');
        });

        // CRM: riwayat kontak dengan customer
        Schema::create('customer_interactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20);  // whatsapp | telepon | instagram | langsung | lainnya
            $table->string('purpose', 20);  // follow_up | promo | ulang_tahun | winback | review | keluhan | lainnya
            $table->text('note')->nullable();
            $table->dateTime('interacted_at');
            $table->timestamps();
            $table->index(['customer_id', 'interacted_at']);
        });

        Schema::create('reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('note')->nullable();
            $table->date('due_date');
            $table->boolean('is_done')->default(false);
            $table->dateTime('done_at')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['is_done', 'due_date']);
        });

        // Tingkatan customer loyal
        Schema::create('loyalty_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->unsignedInteger('min_rentals')->default(0);
            $table->decimal('min_spent', 18, 2)->default(0);
            $table->decimal('discount_percent', 5, 2)->default(0); // saran diskon untuk kasir
            $table->string('benefit')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_tiers');
        Schema::dropIfExists('reminders');
        Schema::dropIfExists('customer_interactions');
        Schema::dropIfExists('contents');
        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hamper_program_id');
            $table->dropConstrainedForeignId('campaign_id');
            $table->dropColumn('marketing_type');
        });
        Schema::dropIfExists('hamper_recipients');
        Schema::dropIfExists('hamper_programs');
        Schema::table('rentals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('promo_id');
            $table->dropColumn('promo_discount');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('campaign_id');
            $table->dropColumn(['birth_date', 'source', 'tags']);
        });
        Schema::dropIfExists('promos');
        Schema::dropIfExists('campaigns');
    }
};
