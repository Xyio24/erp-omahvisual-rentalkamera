<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CctvController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepreciationController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GaRequestController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InvestorController;
use App\Http\Controllers\JournalController;
use App\Http\Controllers\Marketing as Mkt;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\OpeningBalanceController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PeriodController;
use App\Http\Controllers\RentalCalendarController;
use App\Http\Controllers\RentalController;
use App\Http\Controllers\RentalUnitController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login')->middleware('guest');
Route::post('/login', [AuthController::class, 'login'])->middleware(['guest', 'throttle:10,1']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Katalog publik & akun member (tanpa login staf)
require __DIR__.'/catalog.php';

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    // ===== Area GA =====
    // Semua pengguna boleh mengajukan; Owner menyetujui; Akuntan merealisasi.
    Route::resource('ga-requests', GaRequestController::class)->except('destroy');
    Route::post('ga-requests/{gaRequest}/cancel', [GaRequestController::class, 'cancel'])->name('ga-requests.cancel');
    Route::middleware('role:owner')->group(function () {
        Route::post('ga-requests/{gaRequest}/approve', [GaRequestController::class, 'approve'])->name('ga-requests.approve');
        Route::post('ga-requests/{gaRequest}/reject', [GaRequestController::class, 'reject'])->name('ga-requests.reject');
    });
    Route::middleware('role:akuntan')->group(function () {
        Route::post('ga-requests/{gaRequest}/realize', [GaRequestController::class, 'realize'])->name('ga-requests.realize');
        Route::post('ga-requests/{gaRequest}/unrealize', [GaRequestController::class, 'unrealize'])->name('ga-requests.unrealize');
    });
    Route::middleware('role:ga')->group(function () {
        Route::get('cctv/check', [CctvController::class, 'checkForm'])->name('cctv.check');
        Route::post('cctv/check', [CctvController::class, 'storeCheck'])->name('cctv.check.store');
        Route::resource('cctv', CctvController::class)->except('destroy');
        Route::resource('vehicles', VehicleController::class)->except('destroy');
        Route::post('vehicles/{vehicle}/logs', [VehicleController::class, 'storeLog'])->name('vehicles.logs.store');
        Route::delete('vehicle-logs/{log}', [VehicleController::class, 'destroyLog'])->name('vehicles.logs.destroy');
    });

    // ===== Rental / Kasir =====
    Route::middleware('role:kasir,akuntan')->group(function () {
        Route::resource('rentals', RentalController::class)->except('destroy');
        Route::post('rentals/{rental}/payments', [RentalController::class, 'addPayment'])->name('rentals.payments.store');
        Route::delete('rental-payments/{payment}', [RentalController::class, 'deletePayment'])->name('rentals.payments.destroy');
        Route::post('rentals/{rental}/pickup', [RentalController::class, 'pickup'])->name('rentals.pickup');
        Route::post('rentals/{rental}/return', [RentalController::class, 'returnItems'])->name('rentals.return');
        Route::post('rentals/{rental}/cancel', [RentalController::class, 'cancel'])->name('rentals.cancel');
        Route::get('rentals/{rental}/print', [RentalController::class, 'print'])->name('rentals.print');
        Route::get('kalender-rental', RentalCalendarController::class)->name('rental-calendar');
        Route::get('api/units/search', [RentalController::class, 'searchUnits'])->name('api.units.search');
        Route::get('api/promos/check', [RentalController::class, 'checkPromo'])->name('api.promos.check');
    });

    // ===== Customer, CRM & pengingat (kasir, akuntan, marketing) =====
    Route::middleware('role:kasir,akuntan,marketing')->group(function () {
        Route::get('api/customers/search', [RentalController::class, 'searchCustomers'])->name('api.customers.search');
        Route::resource('customers', CustomerController::class)->except('destroy');
        Route::post('customers/{customer}/interactions', [Mkt\CrmController::class, 'storeInteraction'])->name('customers.interactions.store');
        Route::delete('interactions/{interaction}', [Mkt\CrmController::class, 'destroyInteraction'])->name('interactions.destroy');
        Route::get('reminders', [Mkt\ReminderController::class, 'index'])->name('reminders.index');
        Route::post('reminders', [Mkt\ReminderController::class, 'store'])->name('reminders.store');
        Route::post('reminders/{reminder}/done', [Mkt\ReminderController::class, 'done'])->name('reminders.done');
        Route::delete('reminders/{reminder}', [Mkt\ReminderController::class, 'destroy'])->name('reminders.destroy');
    });

    // ===== Marketing =====
    Route::middleware('role:marketing')->prefix('marketing')->name('marketing.')->group(function () {
        Route::get('/', Mkt\MarketingController::class)->name('dashboard');
        Route::get('crm', [Mkt\CrmController::class, 'index'])->name('crm');
        Route::get('loyalty', [Mkt\LoyaltyTierController::class, 'index'])->name('loyalty.index');
        Route::post('loyalty', [Mkt\LoyaltyTierController::class, 'store'])->name('loyalty.store');
        Route::put('loyalty/{tier}', [Mkt\LoyaltyTierController::class, 'update'])->name('loyalty.update');
        Route::delete('loyalty/{tier}', [Mkt\LoyaltyTierController::class, 'destroy'])->name('loyalty.destroy');
        Route::put('loyalty-points/settings', [Mkt\LoyaltyTierController::class, 'pointSettings'])->name('points.settings');
        Route::post('customers/{customer}/points', [Mkt\LoyaltyTierController::class, 'adjustPoints'])->name('points.adjust');
        Route::resource('campaigns', Mkt\CampaignController::class);
        Route::resource('promos', Mkt\PromoController::class)->except('show');
        Route::resource('costs', Mkt\MarketingCostController::class)->except('show');
        Route::resource('hampers', Mkt\HamperController::class);
        Route::post('hampers/{hamper}/generate', [Mkt\HamperController::class, 'generate'])->name('hampers.generate');
        Route::post('hampers/{hamper}/recipients', [Mkt\HamperController::class, 'addRecipient'])->name('hampers.recipients.store');
        Route::post('hampers/{hamper}/recipients/status', [Mkt\HamperController::class, 'updateRecipients'])->name('hampers.recipients.status');
        Route::delete('hamper-recipients/{recipient}', [Mkt\HamperController::class, 'destroyRecipient'])->name('hampers.recipients.destroy');
        Route::get('contents/performance', [Mkt\ContentController::class, 'performance'])->name('contents.performance');
        Route::resource('contents', Mkt\ContentController::class)->except('show');
    });

    // ===== Rencana 90 hari: paket unggulan & benchmark (marketing) =====
    Route::middleware('role:marketing')->prefix('marketing')->name('marketing.')->group(function () {
        Route::resource('packages', Mkt\PackageController::class);
        Route::post('packages/{package}/logs', [Mkt\PackageController::class, 'storeLog'])->name('packages.logs.store');
        Route::delete('package-logs/{log}', [Mkt\PackageController::class, 'destroyLog'])->name('packages.logs.destroy');
        Route::post('competitors/defaults', [Mkt\CompetitorController::class, 'loadDefaults'])->name('competitors.defaults');
        Route::resource('competitors', Mkt\CompetitorController::class)->except('show');
    });

    // ===== Rencana 90 hari: scorecard, rencana kerja, briefing (semua PIC) =====
    Route::middleware('role:marketing,akuntan,kasir,pic')->prefix('marketing')->name('marketing.')->group(function () {
        Route::get('scorecard', [Mkt\ScorecardController::class, 'index'])->name('scorecard');
        Route::post('scorecard/week/{week}', [Mkt\ScorecardController::class, 'save'])->name('scorecard.save')->whereNumber('week');
        Route::put('scorecard/settings', [Mkt\ScorecardController::class, 'settings'])->name('scorecard.settings');
        Route::post('scorecard/defaults', [Mkt\ScorecardController::class, 'loadDefaults'])->name('scorecard.defaults');
        Route::get('kpi/create', [Mkt\ScorecardController::class, 'create'])->name('kpi.create');
        Route::post('kpi', [Mkt\ScorecardController::class, 'store'])->name('kpi.store');
        Route::get('kpi/{metric}/edit', [Mkt\ScorecardController::class, 'edit'])->name('kpi.edit');
        Route::put('kpi/{metric}', [Mkt\ScorecardController::class, 'update'])->name('kpi.update');

        Route::get('plan', [Mkt\PlanController::class, 'index'])->name('plan');
        Route::post('plan/defaults', [Mkt\PlanController::class, 'loadDefaults'])->name('plan.defaults');
        Route::post('plan/tasks', [Mkt\PlanController::class, 'storeTask'])->name('plan.tasks.store');
        Route::put('plan/tasks/{task}', [Mkt\PlanController::class, 'updateTask'])->name('plan.tasks.update');
        Route::delete('plan/tasks/{task}', [Mkt\PlanController::class, 'destroyTask'])->name('plan.tasks.destroy');

        Route::get('briefings', [Mkt\PlanController::class, 'briefings'])->name('briefings.index');
        Route::get('briefings/create', [Mkt\PlanController::class, 'createBriefing'])->name('briefings.create');
        Route::post('briefings', [Mkt\PlanController::class, 'storeBriefing'])->name('briefings.store');
        Route::get('briefings/{briefing}', [Mkt\PlanController::class, 'showBriefing'])->name('briefings.show')->whereNumber('briefing');
        Route::delete('briefings/{briefing}', [Mkt\PlanController::class, 'destroyBriefing'])->name('briefings.destroy');
        Route::post('briefing-actions/{action}/toggle', [Mkt\PlanController::class, 'toggleAction'])->name('briefings.actions.toggle');
    });

    // ===== Inventaris unit rental =====
    Route::middleware('role:pic,kasir,akuntan')->group(function () {
        Route::get('units', [RentalUnitController::class, 'index'])->name('units.index');
        Route::get('units/{unit}', [RentalUnitController::class, 'show'])->name('units.show')->whereNumber('unit');
    });
    Route::middleware('role:pic,akuntan')->group(function () {
        Route::get('units/create', [RentalUnitController::class, 'create'])->name('units.create');
        Route::post('units', [RentalUnitController::class, 'store'])->name('units.store');
        Route::get('units/{unit}/edit', [RentalUnitController::class, 'edit'])->name('units.edit');
        Route::put('units/{unit}', [RentalUnitController::class, 'update'])->name('units.update');
        Route::post('units/{unit}/logs', [RentalUnitController::class, 'addLog'])->name('units.logs.store');
    });

    // ===== Aset tetap =====
    Route::middleware('role:akuntan,pic')->group(function () {
        Route::get('assets', [AssetController::class, 'index'])->name('assets.index');
        Route::get('assets/{asset}', [AssetController::class, 'show'])->name('assets.show')->whereNumber('asset');
    });
    Route::middleware('role:akuntan')->group(function () {
        Route::get('assets/create', [AssetController::class, 'create'])->name('assets.create');
        Route::post('assets', [AssetController::class, 'store'])->name('assets.store');
        Route::get('assets/{asset}/edit', [AssetController::class, 'edit'])->name('assets.edit');
        Route::put('assets/{asset}', [AssetController::class, 'update'])->name('assets.update');
        Route::post('assets/{asset}/dispose', [AssetController::class, 'dispose'])->name('assets.dispose');

        Route::get('depreciation', [DepreciationController::class, 'index'])->name('depreciation.index');
        Route::post('depreciation/{period}', [DepreciationController::class, 'post'])->name('depreciation.post');
        Route::delete('depreciation/{period}', [DepreciationController::class, 'cancel'])->name('depreciation.cancel');

        // ===== Akuntansi =====
        Route::resource('accounts', AccountController::class)->except(['show', 'destroy']);
        Route::resource('journals', JournalController::class)->except(['edit', 'update']);
        Route::get('reports/ledger', [ReportController::class, 'ledger'])->name('reports.ledger');
        Route::get('reports/trial-balance', [ReportController::class, 'trialBalance'])->name('reports.trial');
        Route::get('reports/income-statement', [ReportController::class, 'incomeStatement'])->name('reports.income');
        Route::get('reports/balance-sheet', [ReportController::class, 'balanceSheet'])->name('reports.balance');
        Route::get('reports/rental', [ReportController::class, 'rental'])->name('reports.rental');

        Route::get('periods', [PeriodController::class, 'index'])->name('periods.index');
        Route::post('periods', [PeriodController::class, 'store'])->name('periods.store');
        Route::post('periods/{period}/close', [PeriodController::class, 'close'])->name('periods.close');
        Route::post('periods/{period}/reopen', [PeriodController::class, 'reopen'])->name('periods.reopen');

        Route::get('opening-balance', [OpeningBalanceController::class, 'edit'])->name('opening.edit');
        Route::post('opening-balance', [OpeningBalanceController::class, 'update'])->name('opening.update');

        // ===== Pengeluaran & gaji =====
        Route::resource('expenses', ExpenseController::class)->except('show');
        Route::resource('employees', EmployeeController::class)->except('destroy');
        Route::post('employees/{employee}/advances', [EmployeeController::class, 'storeAdvance'])->name('employees.advances.store');
        Route::delete('employee-advances/{advance}', [EmployeeController::class, 'destroyAdvance'])->name('employees.advances.destroy');
        Route::resource('payrolls', PayrollController::class)->only(['index', 'store', 'show', 'update', 'destroy']);
        Route::post('payrolls/{payroll}/post', [PayrollController::class, 'post'])->name('payrolls.post');
        Route::post('payrolls/{payroll}/unpost', [PayrollController::class, 'unpost'])->name('payrolls.unpost');
        Route::post('payrolls/{payroll}/pay', [PayrollController::class, 'pay'])->name('payrolls.pay');
        Route::post('payrolls/{payroll}/unpay', [PayrollController::class, 'unpay'])->name('payrolls.unpay');
        Route::get('payrolls/{payroll}/slip', [PayrollController::class, 'slip'])->name('payrolls.slip');

        // ===== Investor =====
        Route::resource('investors', InvestorController::class)->except('destroy');
        Route::post('investors/{investor}/settle', [InvestorController::class, 'settle'])->name('investors.settle');
        Route::post('settlements/{settlement}/pay', [InvestorController::class, 'pay'])->name('settlements.pay');
        Route::delete('settlements/{settlement}', [InvestorController::class, 'cancelSettlement'])->name('settlements.destroy');

        // ===== Master & impor =====
        Route::get('master', [MasterController::class, 'index'])->name('master.index');
        Route::post('master/{type}', [MasterController::class, 'store'])->name('master.store');
        Route::put('master/category/{category}', [MasterController::class, 'updateCategory'])->name('master.category.update');
        Route::get('import', [ImportController::class, 'index'])->name('import.index');
        Route::post('import/workbook', [ImportController::class, 'workbook'])->name('import.workbook');
        Route::post('import/customers', [ImportController::class, 'customers'])->name('import.customers');
    });

    // Monitoring Tim (KPI CS & Gudang), serah-terima barang, log prospek, konfirmasi booking
    require __DIR__.'/team-kpi.php';

    // Operasional rental: blokir jadwal, servis alat, stock opname, kebijakan transaksi
    require __DIR__.'/rental-operations.php';

    // Admin katalog online & verifikasi pembayaran booking online
    require __DIR__.'/online-booking.php';

    // Shift & tim: absensi, jadwal shift, serah terima shift, tugas & checklist
    require __DIR__.'/team-shift.php';

    // Keuangan & komunikasi: piutang, tanggungan, mutasi rekening, WhatsApp & riwayat komunikasi
    require __DIR__.'/finance-communication.php';

    Route::middleware('role:owner')->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
    });
});
