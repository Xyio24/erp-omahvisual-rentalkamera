<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([AccountSeeder::class, MasterDataSeeder::class, LoyaltyTierSeeder::class]);

        // Akun owner pertama. Email & password diambil dari .env (ERP_OWNER_EMAIL / ERP_OWNER_PASSWORD).
        // Jika password tidak diisi, dibuat acak dan ditampilkan sekali di terminal.
        $email = env('ERP_OWNER_EMAIL', 'owner@omahvisual.local');

        if (User::where('email', $email)->exists()) {
            return;
        }

        $password = env('ERP_OWNER_PASSWORD') ?: Str::password(16, symbols: false);

        User::create([
            'email' => $email,
            'name' => 'Owner Omah Visual',
            'password' => $password,
            'role' => 'owner',
        ]);

        if (! env('ERP_OWNER_PASSWORD')) {
            $this->command?->warn("Akun owner dibuat: {$email} / {$password}  (catat sekarang, lalu ganti di menu Pengguna)");
        }
    }
}
