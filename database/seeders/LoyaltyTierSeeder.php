<?php

namespace Database\Seeders;

use App\Models\LoyaltyTier;
use Illuminate\Database\Seeder;

/** Tier awal (bisa diubah di menu Marketing > Program Loyalitas). */
class LoyaltyTierSeeder extends Seeder
{
    public function run(): void
    {
        if (LoyaltyTier::exists()) {
            return;
        }
        foreach ([
            ['Bronze', 3, 1000000, 0, 'Ucapan & info promo lebih dulu'],
            ['Silver', 6, 3000000, 5, 'Diskon 5% + prioritas booking akhir pekan'],
            ['Gold', 12, 7500000, 10, 'Diskon 10% + hampers akhir tahun'],
            ['Platinum', 25, 15000000, 15, 'Diskon 15% + hampers + akses alat baru lebih dulu'],
        ] as [$name, $rentals, $spent, $disc, $benefit]) {
            LoyaltyTier::create(['name' => $name, 'min_rentals' => $rentals, 'min_spent' => $spent, 'discount_percent' => $disc, 'benefit' => $benefit]);
        }
    }
}
