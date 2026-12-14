<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pengaturan sederhana key-value (bisa diubah dari aplikasi)
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 100)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Mutasi poin loyalitas: + dapat, - tukar / penyesuaian
        Schema::create('loyalty_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 10); // earn | redeem | adjust
            $table->integer('points');
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'type']);
        });

        Schema::table('rentals', function (Blueprint $table) {
            $table->unsignedInteger('points_redeemed')->default(0)->after('promo_discount');
            $table->decimal('points_discount', 18, 2)->default(0)->after('points_redeemed'); // bagian dari kolom discount
        });

        DB::table('settings')->insert(collect([
            'points.enabled' => '1',
            'points.earn_per' => '10000',   // dapat 1 poin tiap Rp10.000 nilai sewa
            'points.value' => '100',        // 1 poin = Rp100 saat ditukar
            'points.min_redeem' => '50',    // minimal tukar 50 poin
            'points.max_percent' => '50',   // poin maksimal menutup 50% subtotal
        ])->map(fn ($v, $k) => ['key' => $k, 'value' => $v, 'created_at' => now(), 'updated_at' => now()])->values()->all());
    }

    public function down(): void
    {
        Schema::table('rentals', function (Blueprint $table) {
            $table->dropColumn(['points_redeemed', 'points_discount']);
        });
        Schema::dropIfExists('loyalty_points');
        Schema::dropIfExists('settings');
    }
};
