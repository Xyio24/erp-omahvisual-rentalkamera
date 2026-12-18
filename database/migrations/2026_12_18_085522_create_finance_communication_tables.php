<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keuangan & komunikasi: follow-up piutang per invoice, jaminan yang masih dipegang,
 * dan mutasi rekening bank (BRI/BCA) yang dicocokkan dengan jurnal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_interactions', function (Blueprint $table) {
            $table->foreignId('rental_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            $table->date('promised_at')->nullable()->after('note');   // janji bayar dari customer
        });

        Schema::table('rentals', function (Blueprint $table) {
            $table->dateTime('guarantee_returned_at')->nullable()->after('guarantee');
        });
        // Invoice lama yang sudah selesai dianggap jaminannya sudah dikembalikan
        DB::table('rentals')->where('status', 'selesai')->update(['guarantee_returned_at' => DB::raw('returned_at')]);
        DB::table('rentals')->where('status', 'batal')->update(['guarantee_returned_at' => DB::raw('updated_at')]);

        Schema::create('bank_statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained();
            $table->string('bank', 10);                              // bri | bca
            $table->string('original_name');
            $table->date('date_from')->nullable();
            $table->date('date_to')->nullable();
            $table->unsignedInteger('line_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);    // baris yang sudah pernah diimpor
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained();
            $table->date('date');
            $table->string('description', 500);
            $table->decimal('amount', 18, 2);                        // + uang masuk, - uang keluar
            $table->decimal('balance', 18, 2)->nullable();
            $table->string('fingerprint', 64)->unique();
            $table->string('status', 10)->default('belum');          // belum | cocok | abaikan
            $table->foreignId('journal_line_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('notes')->nullable();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('matched_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'status', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_statements');
        Schema::table('rentals', function (Blueprint $table) {
            $table->dropColumn('guarantee_returned_at');
        });
        Schema::table('customer_interactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('rental_id');
            $table->dropColumn('promised_at');
        });
    }
};
