<?php

/*
 * Shift & tim: absensi, jadwal shift, serah terima shift, tugas & checklist.
 * Di-require dari routes/web.php di dalam grup middleware 'auth'.
 * Owner selalu lolos middleware role; peran 'cs' mewarisi hak 'kasir'.
 */

use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ShiftHandoverController;
use App\Http\Controllers\StaffTaskController;
use Illuminate\Support\Facades\Route;

// Semua staf
Route::get('absensi', [AttendanceController::class, 'index'])->name('attendance.index');
Route::post('absensi/masuk', [AttendanceController::class, 'clockIn'])->name('attendance.clock-in');
Route::post('absensi/pulang', [AttendanceController::class, 'clockOut'])->name('attendance.clock-out');
Route::get('jadwal-shift', [ShiftController::class, 'index'])->name('shifts.index');
Route::get('tugas', [StaffTaskController::class, 'index'])->name('staff-tasks.index');
Route::post('tugas/{task}/selesai', [StaffTaskController::class, 'complete'])->name('staff-tasks.complete');
Route::post('checklist/{template}', [StaffTaskController::class, 'saveChecklist'])->name('checklists.save');

Route::middleware('role:super_admin,akuntan')->group(function () {
    Route::get('absensi/rekap', [AttendanceController::class, 'recap'])->name('attendance.recap');
    Route::post('absensi/koreksi', [AttendanceController::class, 'correct'])->name('attendance.correct');
});

Route::middleware('role:owner')->put('absensi/aturan', [AttendanceController::class, 'updatePolicy'])->name('attendance.policy');

Route::middleware('role:super_admin')->group(function () {
    Route::post('jadwal-shift/shift', [ShiftController::class, 'storeShift'])->name('shifts.store');
    Route::put('jadwal-shift/shift/{shift}', [ShiftController::class, 'updateShift'])->name('shifts.update');
    Route::post('jadwal-shift', [ShiftController::class, 'storeSchedule'])->name('shift-schedules.store');
    Route::delete('jadwal-shift/{schedule}', [ShiftController::class, 'destroySchedule'])->name('shift-schedules.destroy');

    Route::post('tugas', [StaffTaskController::class, 'store'])->name('staff-tasks.store');
    Route::post('tugas/{task}/batal', [StaffTaskController::class, 'cancel'])->name('staff-tasks.cancel');
    Route::post('checklist-template', [StaffTaskController::class, 'storeTemplate'])->name('checklist-templates.store');
    Route::put('checklist-template/{template}', [StaffTaskController::class, 'updateTemplate'])->name('checklist-templates.update');
});

Route::middleware('role:kasir,gudang')->group(function () {
    Route::get('serah-terima-shift', [ShiftHandoverController::class, 'index'])->name('shift-handovers.index');
    Route::post('serah-terima-shift', [ShiftHandoverController::class, 'store'])->name('shift-handovers.store');
    Route::get('serah-terima-shift/{handover}', [ShiftHandoverController::class, 'show'])->name('shift-handovers.show');
    Route::post('serah-terima-shift/{handover}/terima', [ShiftHandoverController::class, 'receive'])->name('shift-handovers.receive');
});
