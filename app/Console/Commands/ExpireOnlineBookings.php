<?php

namespace App\Console\Commands;

use App\Services\OnlineBookingService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:expire-online-bookings')]
#[Description('Batalkan booking online yang melewati batas pembayaran tanpa bukti transfer')]
class ExpireOnlineBookings extends Command
{
    public function handle(OnlineBookingService $bookings): int
    {
        $count = $bookings->expireUnpaid();
        $this->info("{$count} booking online dibatalkan.");

        return self::SUCCESS;
    }
}
