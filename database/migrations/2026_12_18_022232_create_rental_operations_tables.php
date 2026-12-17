<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Operasional rental: blokir jadwal unit, servis alat, dan stock opname.
 * Kebijakan transaksi (denda, jaminan, syarat) disimpan di tabel settings yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Unit tidak bisa dibooking pada rentang waktu ini (dipakai internal, dipinjam mitra, dll).
        Schema::create('unit_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_unit_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('reason');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['rental_unit_id', 'starts_at', 'ends_at']);
        });

        // Servis alat ke teknisi/tempat servis. Biaya dijurnal lewat unit_logs saat selesai.
        Schema::create('unit_repairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_unit_id')->constrained()->cascadeOnDelete();
            $table->date('sent_at');
            $table->string('workshop')->nullable(); // tempat servis / teknisi
            $table->text('complaint');
            $table->date('estimated_done_at')->nullable();
            $table->string('status', 20)->default('proses'); // proses | selesai | gagal | batal
            $table->date('finished_at')->nullable();
            $table->decimal('cost', 15, 2)->default(0);
            $table->foreignId('unit_log_id')->nullable()->constrained()->nullOnDelete(); // log penyelesaian (pemegang jurnal biaya)
            $table->text('result_notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stocktakes', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('status', 20)->default('berjalan'); // berjalan | selesai
            $table->string('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stocktake_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stocktake_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_unit_id')->constrained()->cascadeOnDelete();
            $table->string('expected_status', 20); // status unit di sistem saat opname dimulai
            $table->string('expected_position', 40)->nullable();
            $table->string('result', 20)->nullable(); // ada | kurang_lengkap | rusak | tidak_ada | null = belum dicek
            $table->string('position', 40)->nullable(); // posisi aktual
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->unique(['stocktake_id', 'rental_unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stocktake_items');
        Schema::dropIfExists('stocktakes');
        Schema::dropIfExists('unit_repairs');
        Schema::dropIfExists('unit_blocks');
    }
};
