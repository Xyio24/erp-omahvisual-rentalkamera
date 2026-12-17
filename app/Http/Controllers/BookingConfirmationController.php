<?php

namespace App\Http\Controllers;

use App\Models\Rental;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Catat pelaksana konfirmasi booking (dasar atribusi KPI CS). Sekali saja per invoice. */
class BookingConfirmationController extends Controller
{
    public function __invoke(Request $request, Rental $rental)
    {
        $updated = DB::transaction(fn () => Rental::whereKey($rental->id)->whereNull('confirmed_by')->whereIn('status', ['booking', 'disewa'])
            ->update(['confirmed_by' => $request->user()->id, 'confirmed_at' => now()]));

        return back()->with($updated ? 'success' : 'info', $updated ? 'Booking dikonfirmasi atas nama Anda.' : 'Booking sudah dikonfirmasi sebelumnya atau statusnya tidak bisa dikonfirmasi.');
    }
}
