<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        // Jenis alat: Kamera DSLR, Lensa, Lighting, Audio, dst.
        Schema::create('equipment_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('investors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            // persentase bagi hasil default untuk investor, dari pendapatan sewa unit miliknya
            $table->decimal('share_percent', 5, 2)->default(50);
            $table->string('bank_account')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Kategori aset menentukan akun yang dipakai jurnal otomatis
        Schema::create('asset_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('asset_account_id')->constrained('accounts');
            $table->foreignId('accumulated_account_id')->nullable()->constrained('accounts');
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts');
            $table->unsignedSmallInteger('default_life_months')->nullable();
            $table->timestamps();
        });

        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->nullable()->unique(); // no inventaris
            $table->string('name');
            $table->date('purchase_date');
            $table->foreignId('asset_category_id')->constrained();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('equipment_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('serial_number')->nullable();
            $table->string('completeness')->nullable(); // kelengkapan unit
            $table->string('acquisition_note', 20)->nullable(); // baru | bekas
            // true = Aset Penyusutan, false = Aset Tetap (tidak disusutkan)
            $table->boolean('is_depreciable')->default(true);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 18, 2);
            $table->decimal('cost', 18, 2); // harga perolehan = qty x harga
            $table->decimal('residual_value', 18, 2)->default(0);
            $table->unsignedSmallInteger('useful_life_months')->nullable();
            // akumulasi penyusutan saat impor/saldo awal (sebelum ERP dipakai)
            $table->decimal('opening_accumulated', 18, 2)->default(0);
            $table->date('opening_date')->nullable();
            $table->foreignId('payment_account_id')->nullable()->constrained('accounts');
            $table->string('condition', 20)->default('baik'); // baik | rusak | maintenance
            $table->string('status', 20)->default('aktif'); // aktif | hilang | dijual | dihapus
            $table->string('owner_type', 20)->default('omah_visual'); // omah_visual | investor
            $table->foreignId('investor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('purchase_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->date('disposal_date')->nullable();
            $table->foreignId('disposal_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'is_depreciable']);
        });

        Schema::create('asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('period_id')->constrained();
            $table->decimal('amount', 18, 2);
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['asset_id', 'period_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_depreciations');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('asset_categories');
        Schema::dropIfExists('investors');
        Schema::dropIfExists('equipment_types');
        Schema::dropIfExists('brands');
    }
};
