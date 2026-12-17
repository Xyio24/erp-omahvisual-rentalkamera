<?php

/*
 * Katalog publik & akun member (guard 'customer'). Di-require dari routes/web.php di LUAR grup auth staf.
 */

use App\Http\Controllers\Catalog\CartController;
use App\Http\Controllers\Catalog\CatalogController;
use App\Http\Controllers\Member\MemberAccountController;
use App\Http\Controllers\Member\MemberAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('katalog')->group(function () {
    Route::get('/', [CatalogController::class, 'index'])->name('catalog.index');
    Route::get('produk/{product}', [CatalogController::class, 'show'])->name('catalog.show');
    Route::get('keranjang', [CartController::class, 'show'])->name('cart.show');
    Route::post('keranjang/jadwal', [CartController::class, 'period'])->name('cart.period');
    Route::post('keranjang/{product}', [CartController::class, 'add'])->name('cart.add');
    Route::patch('keranjang/{product}', [CartController::class, 'update'])->name('cart.update');
    Route::post('checkout', [CartController::class, 'checkout'])->name('cart.checkout')->middleware(['auth:customer', 'throttle:10,1']);
});

Route::prefix('member')->name('member.')->group(function () {
    Route::middleware('guest:customer')->group(function () {
        Route::get('masuk', [MemberAuthController::class, 'showLogin'])->name('login');
        Route::post('masuk', [MemberAuthController::class, 'login'])->middleware('throttle:10,1');
        Route::get('daftar', [MemberAuthController::class, 'showRegister'])->name('register');
        Route::post('daftar', [MemberAuthController::class, 'register'])->middleware('throttle:5,1');
    });
    Route::middleware('signed')->group(function () {
        Route::get('aktivasi/{customer}', [MemberAuthController::class, 'showActivate'])->name('activate');
        Route::post('aktivasi/{customer}', [MemberAuthController::class, 'activate'])->middleware('throttle:5,1');
    });

    Route::middleware('auth:customer')->group(function () {
        Route::post('keluar', [MemberAuthController::class, 'logout'])->name('logout');
        Route::get('/', [MemberAccountController::class, 'index'])->name('account');
        Route::get('booking/{rental}', [MemberAccountController::class, 'show'])->name('bookings.show');
        Route::post('booking/{rental}/bukti', [MemberAccountController::class, 'uploadProof'])->name('bookings.proof')->middleware('throttle:10,1');
        Route::post('booking/{rental}/batal', [MemberAccountController::class, 'cancel'])->name('bookings.cancel');
        Route::get('bukti/{proof}', [MemberAccountController::class, 'proofFile'])->name('proofs.file');
    });
});
