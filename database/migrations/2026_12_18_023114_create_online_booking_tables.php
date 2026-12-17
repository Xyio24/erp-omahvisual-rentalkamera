<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Katalog publik & booking online: produk katalog (kelompok unit), akun member di tabel customers,
 * asal & batas bayar booking, serta bukti transfer yang diverifikasi CS/Kasir.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Produk di katalog = sekumpulan unit sejenis (mis. 3 unit Sony A6400). Stok = unit yang kosong.
        Schema::create('catalog_products', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('category')->nullable();
            $table->text('description')->nullable();
            $table->text('includes')->nullable(); // kelengkapan yang didapat penyewa
            $table->string('photo_path')->nullable(); // disk public
            $table->boolean('is_published')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('rental_units', function (Blueprint $table) {
            $table->foreignId('catalog_product_id')->nullable()->after('global_name')->constrained()->nullOnDelete();
        });

        // Akun member: login dengan nomor WhatsApp + password. Kosong = belum punya akun.
        Schema::table('customers', function (Blueprint $table) {
            $table->string('email')->nullable()->after('phone');
            $table->string('password')->nullable()->after('email');
            $table->rememberToken()->after('password');
            $table->dateTime('last_login_at')->nullable()->after('remember_token');
        });

        Schema::table('rentals', function (Blueprint $table) {
            $table->string('source', 20)->default('kasir')->after('status'); // kasir | online
            $table->dateTime('payment_due_at')->nullable()->after('due_at'); // booking online batal otomatis bila lewat & belum bayar
        });

        Schema::create('payment_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rental_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->string('sender_name')->nullable(); // nama pemilik rekening pengirim
            $table->string('file_path'); // disk local (privat)
            $table->string('status', 20)->default('menunggu'); // menunggu | diterima | ditolak
            $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete(); // rekening penerima saat diterima
            $table->foreignId('rental_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('reject_reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_proofs');
        Schema::table('rentals', fn (Blueprint $table) => $table->dropColumn(['source', 'payment_due_at']));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn(['email', 'password', 'remember_token', 'last_login_at']));
        Schema::table('rental_units', fn (Blueprint $table) => $table->dropConstrainedForeignId('catalog_product_id'));
        Schema::dropIfExists('catalog_products');
    }
};
