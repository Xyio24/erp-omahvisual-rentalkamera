<?php

/*
 * Keuangan & komunikasi: piutang & follow-up, tanggungan customer, mutasi rekening, WhatsApp & riwayat komunikasi.
 * Di-require dari routes/web.php di dalam grup middleware 'auth'.
 * Owner selalu lolos middleware role; peran 'cs' mewarisi hak 'kasir'.
 */

use App\Http\Controllers\BankStatementController;
use App\Http\Controllers\CommunicationController;
use App\Http\Controllers\CustomerObligationController;
use App\Http\Controllers\ReceivableController;
use Illuminate\Support\Facades\Route;

Route::middleware('role:kasir,akuntan')->group(function () {
    Route::get('piutang', [ReceivableController::class, 'index'])->name('receivables.index');
    Route::post('piutang/{rental}/follow-up', [ReceivableController::class, 'followUp'])->name('receivables.follow-up');
    Route::get('tanggungan', [CustomerObligationController::class, 'index'])->name('customer-obligations.index');
    Route::post('tanggungan/{rental}/kembalikan-jaminan', [CustomerObligationController::class, 'returnGuarantee'])->name('customer-obligations.return-guarantee');
});

Route::middleware('role:akuntan')->group(function () {
    Route::get('piutang/saldo-bulanan', [ReceivableController::class, 'monthly'])->name('receivables.monthly');
    Route::get('mutasi-rekening', [BankStatementController::class, 'index'])->name('bank-statements.index');
    Route::post('mutasi-rekening', [BankStatementController::class, 'store'])->name('bank-statements.store');
    Route::delete('mutasi-rekening/{statement}', [BankStatementController::class, 'destroy'])->name('bank-statements.destroy');
    Route::post('mutasi-rekening/baris/{line}/cocokkan', [BankStatementController::class, 'match'])->name('bank-statements.match');
    Route::post('mutasi-rekening/baris/{line}/abaikan', [BankStatementController::class, 'ignore'])->name('bank-statements.ignore');
    Route::post('mutasi-rekening/baris/{line}/reset', [BankStatementController::class, 'reset'])->name('bank-statements.reset');
});

Route::middleware('role:kasir,akuntan,marketing')->group(function () {
    Route::get('komunikasi', [CommunicationController::class, 'index'])->name('communications.index');
    Route::post('komunikasi/whatsapp', [CommunicationController::class, 'sendWhatsapp'])->name('communications.whatsapp');
});

Route::middleware('role:owner')->group(function () {
    Route::get('template-pesan', [CommunicationController::class, 'editTemplates'])->name('message-templates.edit');
    Route::put('template-pesan', [CommunicationController::class, 'updateTemplates'])->name('message-templates.update');
});
