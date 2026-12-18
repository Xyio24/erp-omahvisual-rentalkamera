<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shift & tim: daftar shift, jadwal shift, absensi, serah terima shift,
 * checklist buka/tutup toko, dan tugas harian staf.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Akun login staf ditautkan ke data karyawan (penggajian) untuk absensi
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->unique()->after('id')->constrained()->nullOnDelete();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50);
            $table->time('start_time');
            $table->time('end_time');           // lebih kecil dari start_time = lewat tengah malam
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('shift_schedules', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->unique(['date', 'shift_id', 'employee_id']);
            $table->index(['employee_id', 'date']);
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->dateTime('clock_in')->nullable();
            $table->dateTime('clock_out')->nullable();
            $table->unsignedInteger('late_minutes')->default(0);
            $table->string('status', 10)->default('hadir'); // hadir | telat | izin | sakit | alpa | libur
            $table->string('notes')->nullable();
            $table->foreignId('corrected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
        });

        Schema::create('shift_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();           // yang menyerahkan
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->decimal('opening_cash', 18, 2)->default(0);
            $table->decimal('cash_in', 18, 2)->default(0);         // dari jurnal Kas Tunai selama shift
            $table->decimal('cash_out', 18, 2)->default(0);
            $table->decimal('counted_cash', 18, 2)->default(0);    // hasil hitung fisik laci
            $table->text('notes')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('received_at')->nullable();
            $table->string('receiver_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->foreignId('shift_id')->nullable()->constrained()->nullOnDelete();
            $table->text('items');                                 // satu baris = satu poin
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('checklist_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('checklist_template_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->json('items');                                 // [{label, done, note}]
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['checklist_template_id', 'date']);
        });

        Schema::create('staff_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('detail')->nullable();
            $table->foreignId('assigned_to')->constrained('users')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('due_at')->nullable();
            $table->string('status', 10)->default('belum');       // belum | selesai | batal
            $table->dateTime('completed_at')->nullable();
            $table->string('completion_notes')->nullable();
            $table->timestamps();
            $table->index(['assigned_to', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_tasks');
        Schema::dropIfExists('checklist_runs');
        Schema::dropIfExists('checklist_templates');
        Schema::dropIfExists('shift_handovers');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('shift_schedules');
        Schema::dropIfExists('shifts');
        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
