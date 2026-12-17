<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monitoring Tim (KPI CS & Gudang) — VERSI UJI.
 * Hanya menyimpan siapa melakukan apa dan kapan. Tidak menyimpan isi chat atau data pribadi.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Pelaksana konfirmasi booking (BUKAN pembuat invoice / pengimpor = rentals.user_id).
        Schema::table('rentals', function (Blueprint $table) {
            $table->foreignId('confirmed_by')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->dateTime('confirmed_at')->nullable()->after('confirmed_by');
        });

        // Serah-terima fisik alat: keluar (ke pelanggan) / masuk (kembali). Satu rental bisa punya
        // beberapa serah-terima masuk (retur parsial).
        Schema::create('rental_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 10); // keluar | masuk
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete(); // pelaksana tercatat
            $table->foreignId('handoff_from')->nullable()->constrained('users')->nullOnDelete(); // petugas sebelumnya (oper tugas), info saja
            $table->dateTime('scheduled_at')->nullable(); // jadwal ambil / jatuh tempo saat dicatat
            $table->dateTime('performed_at');
            // null = keterlambatan belum diverifikasi; pelanggan = bukan kesalahan petugas; internal = terverifikasi kesalahan internal
            $table->string('delay_reason', 20)->nullable();
            $table->unsignedSmallInteger('checklist_total')->nullable(); // null = checklist tidak dicatat (N/A)
            $table->unsignedSmallInteger('checklist_done')->nullable();
            $table->json('checklist')->nullable(); // butir checklist yang dicentang
            $table->string('status', 20)->default('selesai'); // selesai | dibatalkan
            $table->string('source', 20)->default('manual'); // manual | impor
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); // pencatat, bukan dasar atribusi
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->index(['direction', 'performed_at']);
        });

        Schema::create('rental_handover_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_handover_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_unit_id')->constrained();
            $table->string('issue_type', 20)->nullable(); // null | rusak | hilang | selisih (kelengkapan kurang/beda)
            // belum | terkonfirmasi | bukan_petugas | tidak_terbukti
            $table->string('issue_verification', 20)->nullable();
            $table->string('issue_note')->nullable();
            $table->timestamps();
            $table->unique(['rental_handover_id', 'rental_item_id']);
        });

        // Log prospek: HANYA stempel waktu (pesan masuk pertama, balasan pertama), tanpa isi percakapan.
        Schema::create('cs_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel', 20)->nullable();
            $table->dateTime('inbound_at')->nullable(); // null = tidak ada log (N/A untuk SLA)
            $table->dateTime('first_response_at')->nullable();
            $table->foreignId('first_response_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete(); // PIC terakhir (setelah oper)
            $table->foreignId('handoff_from')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('terbuka'); // terbuka | terkonversi | gugur | dibatalkan (data tidak valid)
            $table->foreignId('converted_rental_id')->nullable()->constrained('rentals')->nullOnDelete();
            $table->string('source', 20)->default('manual');
            $table->timestamps();
            $table->index(['inbound_at']);
        });

        // Target bulanan. user_id null = target default tim.
        Schema::create('kpi_targets', function (Blueprint $table) {
            $table->id();
            $table->string('team', 10); // cs | gudang
            $table->string('metric', 30);
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('value', 10, 2);
            $table->timestamps();
            $table->unique(['team', 'metric', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kpi_targets');
        Schema::dropIfExists('cs_leads');
        Schema::dropIfExists('rental_handover_items');
        Schema::dropIfExists('rental_handovers');
        Schema::table('rentals', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn('confirmed_at');
        });
    }
};
