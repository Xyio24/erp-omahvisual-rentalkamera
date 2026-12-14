<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Unit yang disewakan (Inventory Rental)
        Schema::create('rental_units', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->nullable()->unique(); // kode barang
            $table->string('name'); // nama unit
            $table->string('global_name')->nullable(); // nama global
            $table->string('group_name')->nullable(); // jenis alat: KAMERA, LENSA, LIVECAM EQUIPMENT ...
            $table->foreignId('equipment_type_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->string('completeness')->nullable();
            $table->string('position', 40)->nullable(); // posisi di almari
            // tersedia | disewa | maintenance | rusak | hilang
            $table->string('status', 20)->default('tersedia');
            $table->decimal('price_24h', 18, 2)->default(0);
            $table->decimal('price_12h', 18, 2)->nullable();
            $table->decimal('price_6h', 18, 2)->nullable();
            $table->decimal('price_member', 18, 2)->nullable();
            $table->string('owner_type', 20)->default('omah_visual'); // omah_visual | investor
            $table->foreignId('investor_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('investor_share_percent', 5, 2)->nullable(); // override persentase investor
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Log PIC inventaris: cek, maintenance, rusak, hilang
        Schema::create('unit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_unit_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('type', 20); // cek | maintenance | rusak | perbaikan_selesai | hilang
            $table->decimal('cost', 18, 2)->default(0);
            $table->foreignId('payment_account_id')->nullable()->constrained('accounts');
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable()->index();
            $table->string('id_number', 40)->nullable(); // NIK / kartu identitas
            $table->string('instagram')->nullable();
            $table->text('address')->nullable();
            $table->string('segment', 20)->nullable(); // mahasiswa | pelajar | pekerja | umum
            $table->boolean('is_member')->default(false);
            $table->boolean('is_blacklisted')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Invoice sewa
        Schema::create('rentals', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('customer_id')->constrained();
            $table->dateTime('pickup_at');
            $table->dateTime('due_at');
            $table->dateTime('picked_up_at')->nullable();
            $table->dateTime('returned_at')->nullable();
            // booking | disewa | selesai | batal
            $table->string('status', 20)->default('booking');
            $table->boolean('has_issue')->default(false); // BERMASALAH
            $table->decimal('subtotal', 18, 2)->default(0);
            $table->decimal('discount', 18, 2)->default(0);
            $table->decimal('late_fee', 18, 2)->default(0); // denda keterlambatan
            $table->decimal('damage_fee', 18, 2)->default(0); // denda kerusakan/kehilangan
            $table->decimal('total', 18, 2)->default(0);
            $table->decimal('paid', 18, 2)->default(0);
            $table->string('guarantee')->nullable(); // jaminan (KTP, KTM, dll)
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // CS/kasir
            $table->foreignId('revenue_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'pickup_at']);
        });

        Schema::create('rental_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_unit_id')->constrained();
            $table->string('rate_type', 10)->default('24h'); // 24h | 12h | 6h | member
            $table->decimal('unit_price', 18, 2);
            $table->decimal('quantity', 8, 2)->default(1); // jumlah periode (hari/blok)
            $table->decimal('subtotal', 18, 2);
            $table->string('return_condition', 20)->nullable(); // normal | rusak | hilang
            $table->timestamps();
        });

        Schema::create('rental_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained()->cascadeOnDelete();
            $table->dateTime('paid_at');
            $table->decimal('amount', 18, 2); // negatif = pengembalian dana
            $table->foreignId('account_id')->constrained('accounts'); // Kas Tunai, BCA, QRIS...
            $table->string('type', 20)->default('pembayaran'); // dp | pembayaran | refund
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        // Bagi hasil investor per periode
        Schema::create('investor_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investor_id')->constrained();
            $table->foreignId('period_id')->constrained();
            $table->decimal('gross_revenue', 18, 2);
            $table->decimal('amount', 18, 2);
            $table->json('details')->nullable();
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->foreignId('paid_account_id')->nullable()->constrained('accounts');
            $table->foreignId('paid_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->timestamps();
            $table->unique(['investor_id', 'period_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_settlements');
        Schema::dropIfExists('rental_payments');
        Schema::dropIfExists('rental_items');
        Schema::dropIfExists('rentals');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('unit_logs');
        Schema::dropIfExists('rental_units');
    }
};
