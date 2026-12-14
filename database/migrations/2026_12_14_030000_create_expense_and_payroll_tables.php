<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pengeluaran operasional (listrik, internet, ATK, transport, dll)
        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->date('date');
            $table->foreignId('expense_account_id')->constrained('accounts');
            $table->foreignId('payment_account_id')->constrained('accounts');
            $table->decimal('amount', 18, 2);
            $table->string('description');
            $table->string('vendor')->nullable();
            $table->string('receipt_path')->nullable(); // foto/scan nota
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index('date');
        });

        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('employment_type', 20)->default('tetap'); // tetap | part_time | magang
            $table->decimal('base_salary', 18, 2)->default(0);
            $table->decimal('allowance', 18, 2)->default(0); // tunjangan/insentif tetap
            $table->string('phone', 30)->nullable();
            $table->string('bank_account')->nullable();
            $table->date('join_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        // Kasbon karyawan (dipotong saat gajian)
        Schema::create('employee_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->decimal('amount', 18, 2);
            $table->foreignId('account_id')->constrained('accounts');
            $table->string('notes')->nullable();
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('payrolls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained();
            $table->string('status', 10)->default('draft'); // draft | posted | paid
            $table->date('posted_date')->nullable();
            $table->foreignId('journal_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->foreignId('paid_account_id')->nullable()->constrained('accounts');
            $table->foreignId('paid_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique('period_id');
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained();
            $table->decimal('base_salary', 18, 2)->default(0);
            $table->decimal('allowance', 18, 2)->default(0);
            $table->decimal('bonus', 18, 2)->default(0); // lembur / bonus / THR
            $table->decimal('advance_deduction', 18, 2)->default(0); // potong kasbon
            $table->decimal('other_deduction', 18, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->unique(['payroll_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');
        Schema::dropIfExists('payrolls');
        Schema::dropIfExists('employee_advances');
        Schema::dropIfExists('employees');
        Schema::dropIfExists('expenses');
    }
};
