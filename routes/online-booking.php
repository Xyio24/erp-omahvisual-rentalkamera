<?php

/*
 * Admin katalog & booking online. Di-require dari routes/web.php di dalam grup middleware 'auth'.
 */

use App\Http\Controllers\CatalogProductController;
use App\Http\Controllers\OnlineBookingController;
use Illuminate\Support\Facades\Route;

Route::middleware('role:kasir,marketing')->group(function () {
    Route::post('katalog-online/dari-unit', [CatalogProductController::class, 'generate'])->name('catalog-products.generate');
    Route::resource('katalog-online', CatalogProductController::class)->except('show')
        ->parameters(['katalog-online' => 'catalogProduct'])->names('catalog-products');
});

Route::middleware('role:kasir')->group(function () {
    Route::get('booking-online', [OnlineBookingController::class, 'index'])->name('online-bookings.index');
    Route::post('booking-online/bukti/{proof}/terima', [OnlineBookingController::class, 'approve'])->name('online-bookings.approve');
    Route::post('booking-online/bukti/{proof}/tolak', [OnlineBookingController::class, 'reject'])->name('online-bookings.reject');
    Route::get('booking-online/bukti/{proof}', [OnlineBookingController::class, 'proofFile'])->name('online-bookings.proof');
    Route::post('customers/{customer}/link-aktivasi', [OnlineBookingController::class, 'activationLink'])->name('customers.activation-link');
});
