<?php

/*
 * Operasional rental. Di-require dari routes/web.php di dalam grup middleware 'auth'.
 * Owner selalu lolos middleware role; peran 'cs' mewarisi hak 'kasir'.
 */

use App\Http\Controllers\RentalPolicyController;
use App\Http\Controllers\StocktakeController;
use App\Http\Controllers\UnitBlockController;
use App\Http\Controllers\UnitRepairController;
use Illuminate\Support\Facades\Route;

Route::middleware('role:kasir,pic,akuntan')->group(function () {
    Route::get('blokir-jadwal', [UnitBlockController::class, 'index'])->name('unit-blocks.index');
    Route::post('blokir-jadwal', [UnitBlockController::class, 'store'])->name('unit-blocks.store');
    Route::delete('blokir-jadwal/{block}', [UnitBlockController::class, 'destroy'])->name('unit-blocks.destroy');
});

Route::middleware('role:pic,gudang,akuntan')->group(function () {
    Route::get('servis', [UnitRepairController::class, 'index'])->name('unit-repairs.index');
    Route::post('servis', [UnitRepairController::class, 'store'])->name('unit-repairs.store');
    Route::post('servis/{repair}/selesai', [UnitRepairController::class, 'finish'])->name('unit-repairs.finish');

    Route::get('stock-opname', [StocktakeController::class, 'index'])->name('stocktakes.index');
    Route::post('stock-opname', [StocktakeController::class, 'store'])->name('stocktakes.store');
    Route::get('stock-opname/{stocktake}', [StocktakeController::class, 'show'])->name('stocktakes.show');
    Route::put('stock-opname/{stocktake}', [StocktakeController::class, 'update'])->name('stocktakes.update');
});

Route::middleware('role:owner')->group(function () {
    Route::get('kebijakan-transaksi', [RentalPolicyController::class, 'edit'])->name('rental-policy.edit');
    Route::put('kebijakan-transaksi', [RentalPolicyController::class, 'update'])->name('rental-policy.update');
});
