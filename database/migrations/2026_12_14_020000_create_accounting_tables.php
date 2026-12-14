<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bagan akun (Chart of Accounts)
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name');
            // aset | kewajiban | ekuitas | pendapatan | beban
            $table->string('type', 20);
            // ASET LANCAR, ASET TETAP, KEWAJIBAN, EKUITAS, PENDAPATAN, BEBAN LANGSUNG, BEBAN TIDAK LANGSUNG
            $table->string('group', 40);
            // D = saldo normal debet, K = saldo normal kredit
            $table->char('normal_balance', 1);
            // Bisa dipakai sebagai metode pembayaran (kas/bank/QRIS)
            $table->boolean('is_cash')->default(false);
            $table->boolean('is_active')->default(true);
            $table->string('description')->nullable();
            $table->timestamps();
        });

        // Periode akuntansi bulanan
        Schema::create('periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 10)->default('open'); // open | closed
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        // Jurnal (header)
        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->date('date');
            $table->string('description');
            // manual | opening | asset_purchase | depreciation | asset_disposal | rental | rental_payment | investor | unit_maintenance | closing
            $table->string('source', 30)->default('manual');
            $table->nullableMorphs('sourceable');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['date', 'source']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->string('memo')->nullable();
            $table->timestamps();
            $table->index('account_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journals');
        Schema::dropIfExists('periods');
        Schema::dropIfExists('accounts');
    }
};
