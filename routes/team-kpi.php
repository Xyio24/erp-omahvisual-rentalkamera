<?php

/*
 * Monitoring Tim (KPI CS & Gudang) + pencatatan pendukungnya.
 * Di-require dari routes/web.php di dalam grup middleware 'auth'.
 * Catatan: Owner selalu lolos middleware role (EnsureRole); peran 'cs' mewarisi hak 'kasir' (User::ROLE_INHERITS).
 */

use App\Http\Controllers\BookingConfirmationController;
use App\Http\Controllers\HandoverController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\TeamKpiController;
use Illuminate\Support\Facades\Route;

// Monitoring & verifikasi — khusus Owner / Super Admin
Route::middleware('role:super_admin')->prefix('monitoring-tim')->name('team-kpi.')->group(function () {
    Route::get('/', [TeamKpiController::class, 'index'])->name('index');
    Route::get('pengaturan', [TeamKpiController::class, 'settings'])->name('settings');
    Route::post('pengaturan', [TeamKpiController::class, 'saveSettings'])->name('settings.save');
    Route::get('verifikasi', [TeamKpiController::class, 'verify'])->name('verify');
    Route::post('verifikasi/serah-terima/{handover}', [TeamKpiController::class, 'verifyDelay'])->name('verify.delay');
    Route::post('verifikasi/item/{item}', [TeamKpiController::class, 'verifyIssue'])->name('verify.issue');
});

// CS / Frontline (dan Kasir): konfirmasi booking & log prospek
Route::middleware('role:kasir')->group(function () {
    Route::post('rentals/{rental}/confirm', BookingConfirmationController::class)->name('rentals.confirm');
    Route::get('prospek', [LeadController::class, 'index'])->name('leads.index');
    Route::post('prospek', [LeadController::class, 'store'])->name('leads.store');
    Route::post('prospek/{lead}/respons', [LeadController::class, 'respond'])->name('leads.respond');
    Route::post('prospek/{lead}/oper', [LeadController::class, 'handoff'])->name('leads.handoff');
    Route::post('prospek/{lead}/status', [LeadController::class, 'status'])->name('leads.status');
});

// Gudang (dan PIC Inventaris): serah-terima barang keluar/masuk
Route::middleware('role:gudang,pic')->group(function () {
    Route::get('serah-terima', [HandoverController::class, 'index'])->name('handovers.index');
    Route::get('serah-terima/catat', [HandoverController::class, 'create'])->name('handovers.create');
    Route::post('serah-terima', [HandoverController::class, 'store'])->name('handovers.store');
});
// Batalkan catatan salah input: pelaksana (hari yang sama) atau Owner/Super Admin — aturan rinci di controller
Route::middleware('role:gudang,pic,super_admin')->post('serah-terima/{handover}/batal', [HandoverController::class, 'void'])->name('handovers.void');
