<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Area GA (General Affairs): CCTV, kendaraan, dan pengajuan GA dengan approval Owner. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cctv_cameras', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();          // mis. CAM-01
            $table->string('name');                        // mis. Gudang alat - pojok kiri
            $table->string('location')->nullable();
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('recorder')->nullable();        // nama NVR/DVR
            $table->unsignedSmallInteger('channel')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->unsignedSmallInteger('retention_days')->nullable(); // lama rekaman tersimpan
            $table->date('install_date')->nullable();
            $table->string('status', 20)->default('aktif'); // aktif | bermasalah | perbaikan | nonaktif
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Satu sesi cek CCTV (harian/mingguan) berisi hasil per kamera
        Schema::create('cctv_checks', function (Blueprint $table) {
            $table->id();
            $table->dateTime('checked_at');
            $table->boolean('recorder_ok')->default(true);           // NVR/DVR menyala & merekam
            $table->unsignedSmallInteger('recording_days')->nullable(); // rekaman tersedia berapa hari ke belakang
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('cctv_check_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cctv_check_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cctv_camera_id')->constrained()->cascadeOnDelete();
            $table->string('result', 20)->default('ok'); // ok | offline | tidak_rekam | buram | sudut_bergeser
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate_number', 20)->unique();
            $table->string('name');                         // mis. Grand Max Box
            $table->string('type', 20)->default('mobil');   // mobil | motor
            $table->string('brand')->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('color', 40)->nullable();
            $table->string('chassis_number')->nullable();
            $table->string('engine_number')->nullable();
            $table->string('holder')->nullable();           // pemegang / driver
            $table->date('tax_due_date')->nullable();       // pajak tahunan
            $table->date('stnk_due_date')->nullable();      // ganti plat 5 tahunan
            $table->date('kir_due_date')->nullable();
            $table->date('insurance_due_date')->nullable();
            $table->unsignedInteger('current_km')->default(0);
            $table->date('last_service_date')->nullable();
            $table->unsignedInteger('last_service_km')->nullable();
            $table->unsignedInteger('service_interval_km')->nullable();
            $table->unsignedSmallInteger('service_interval_months')->nullable();
            $table->string('status', 20)->default('aktif'); // aktif | servis | nonaktif
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('ga_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->date('date');
            $table->string('category', 20);                  // maintenance | cctv | kendaraan | pengadaan | lainnya
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('priority', 10)->default('normal'); // rendah | normal | tinggi | darurat
            $table->decimal('estimated_cost', 18, 2)->default(0);
            $table->string('photo_path')->nullable();
            $table->foreignId('cctv_camera_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained()->nullOnDelete(); // aset yang diperbaiki
            $table->string('status', 15)->default('diajukan'); // diajukan | disetujui | ditolak | selesai | dibatalkan
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->decimal('approved_amount', 18, 2)->nullable();
            $table->string('approval_note')->nullable();
            // realisasi oleh akuntan
            $table->date('realized_date')->nullable();
            $table->foreignId('realized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('actual_cost', 18, 2)->nullable();
            $table->string('vendor')->nullable();
            $table->string('realization_type', 10)->nullable(); // beban | aset
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts');
            $table->foreignId('payment_account_id')->nullable()->constrained('accounts');
            $table->foreignId('asset_category_id')->nullable()->constrained();
            $table->foreignId('result_asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('vehicle_km')->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('realization_note')->nullable();
            $table->timestamps();
            $table->index(['status', 'category']);
        });

        Schema::create('vehicle_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('type', 20);                     // bbm | tol_parkir | servis | pajak | cuci | km | lainnya
            $table->unsignedInteger('km')->nullable();
            $table->decimal('amount', 18, 2)->default(0);
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts');
            $table->foreignId('payment_account_id')->nullable()->constrained('accounts');
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ga_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('receipt_path')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_logs');
        Schema::dropIfExists('ga_requests');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('cctv_check_items');
        Schema::dropIfExists('cctv_checks');
        Schema::dropIfExists('cctv_cameras');
    }
};
