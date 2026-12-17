<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rencana 90 hari Marketing: scorecard KPI mingguan, paket unggulan, benchmark pesaing,
 * rencana kerja mingguan & briefing. Hanya membuat tabel kosong; data awal dimuat lewat tombol di aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Definisi metrik scorecard
        Schema::create('kpi_metrics', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->text('formula')->nullable();             // rumus
            $table->string('source')->nullable();            // sumber data
            $table->string('unit', 10)->default('jumlah');   // rupiah | persen | jumlah
            $table->string('direction', 10)->default('higher'); // higher = makin tinggi makin baik | lower
            $table->string('target_mode', 20)->default('absolute'); // pct_change | pts_change | absolute | keep_baseline
            $table->decimal('target_value', 18, 2)->nullable();
            $table->decimal('baseline', 18, 2)->nullable();  // per minggu; kosong = belum ada baseline
            $table->string('baseline_note')->nullable();
            $table->string('pic', 60)->nullable();           // peran penanggung jawab, bukan data pribadi
            $table->string('auto_key', 30)->nullable();      // kunci hitung otomatis dari data rental ERP
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Angka aktual per minggu
        Schema::create('kpi_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_metric_id')->constrained()->cascadeOnDelete();
            $table->date('week_start');
            $table->decimal('actual', 18, 2)->nullable();
            $table->text('note')->nullable();
            $table->text('action')->nullable();              // aksi koreksi
            $table->date('action_due')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['kpi_metric_id', 'week_start']);
        });

        // Paket unggulan
        Schema::create('rental_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('purpose')->nullable();           // kebutuhan: wisuda, vlog, podcast, wedding lite
            $table->text('description')->nullable();
            $table->decimal('price_24h', 18, 2)->default(0); // harga paket per 24 jam
            $table->decimal('consumable_cost', 18, 2)->default(0); // biaya habis pakai/cleaning per sewa
            $table->decimal('payment_fee_percent', 5, 2)->default(0);
            $table->string('status', 20)->default('uji');    // draft | uji | aktif | stop
            $table->date('test_start')->nullable();
            $table->date('test_end')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('rental_package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rental_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('item_name')->nullable();         // untuk barang yang tidak ada di daftar unit
            $table->decimal('item_value', 18, 2)->default(0); // nilai normal per 24 jam bila bukan unit
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->timestamps();
        });

        // Log uji paket: ditawarkan vs diambil
        Schema::create('rental_package_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_package_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('offered')->default(0);
            $table->unsignedInteger('taken')->default(0);
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Benchmark pesaing (sumber publik)
        Schema::create('competitors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('area')->nullable();
            $table->boolean('is_outside_city')->default(false); // pembanding luar kota
            $table->string('equipment')->nullable();         // alat setara yang dibandingkan
            $table->decimal('price_min', 18, 2)->nullable();
            $table->decimal('price_max', 18, 2)->nullable();
            $table->string('price_basis', 20)->default('24 jam'); // 24 jam | 12 jam | per hari
            $table->text('package_contents')->nullable();
            $table->string('requirements')->nullable();      // syarat / jaminan
            $table->string('delivery')->nullable();          // ambil / antar
            $table->string('booking_method')->nullable();
            $table->decimal('rating', 3, 1)->nullable();
            $table->unsignedInteger('review_count')->nullable();
            $table->text('review_themes')->nullable();
            $table->string('source_url', 500)->nullable();
            $table->string('source_date')->nullable();       // tanggal terbit sumber
            $table->date('checked_at')->nullable();          // tanggal cek
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Rencana kerja mingguan
        Schema::create('plan_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('week_no');
            $table->string('focus')->nullable();
            $table->string('title');
            $table->text('detail')->nullable();
            $table->string('output')->nullable();            // hasil yang dicek
            $table->string('pic', 100)->nullable();
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('belum');  // belum | jalan | selesai | terhambat
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Briefing mingguan 20 menit
        Schema::create('briefings', function (Blueprint $table) {
            $table->id();
            $table->date('meeting_date');
            $table->string('leader', 100)->nullable();
            $table->text('incidents')->nullable();           // menit 0-3
            $table->text('problems')->nullable();            // menit 8-13
            $table->text('decisions')->nullable();           // menit 15-18
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('briefing_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('briefing_id')->constrained()->cascadeOnDelete();
            $table->string('action');
            $table->string('owner', 100)->nullable();
            $table->date('due_date')->nullable();
            $table->boolean('is_done')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('briefing_actions');
        Schema::dropIfExists('briefings');
        Schema::dropIfExists('plan_tasks');
        Schema::dropIfExists('competitors');
        Schema::dropIfExists('rental_package_logs');
        Schema::dropIfExists('rental_package_items');
        Schema::dropIfExists('rental_packages');
        Schema::dropIfExists('kpi_entries');
        Schema::dropIfExists('kpi_metrics');
    }
};
