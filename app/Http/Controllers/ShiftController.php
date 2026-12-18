<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Daftar shift & jadwal shift mingguan. Semua staf bisa melihat; Super Admin mengatur. */
class ShiftController extends Controller
{
    public function index(Request $request): View
    {
        $start = Carbon::parse($request->query('minggu', today()->toDateString()))->startOfWeek();
        $days = collect(range(0, 6))->map(fn (int $i) => $start->copy()->addDays($i));

        return view('shifts.index', [
            'title' => 'Jadwal Shift',
            'start' => $start,
            'days' => $days,
            'shifts' => Shift::orderByDesc('is_active')->orderBy('start_time')->get(),
            'schedules' => ShiftSchedule::with(['shift', 'employee:id,name'])
                ->whereBetween('date', [$start->toDateString(), $start->copy()->addDays(6)->toDateString()])->get()
                ->groupBy(fn (ShiftSchedule $s) => $s->date->toDateString().'|'.$s->shift_id),
            'employees' => Employee::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function storeShift(Request $request): RedirectResponse
    {
        Shift::create($this->validatedShift($request));

        return back()->with('success', 'Shift ditambahkan.');
    }

    public function updateShift(Request $request, Shift $shift): RedirectResponse
    {
        $shift->update($this->validatedShift($request) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('success', 'Shift diperbarui.');
    }

    /** Jadwalkan beberapa karyawan pada satu shift untuk rentang tanggal (opsional hanya hari tertentu). */
    public function storeSchedule(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'shift_id' => 'required|exists:shifts,id', 'employee_ids' => 'required|array|min:1', 'employee_ids.*' => 'exists:employees,id',
            'date_from' => 'required|date', 'date_to' => 'required|date|after_or_equal:date_from',
            'weekdays' => 'nullable|array', 'weekdays.*' => 'integer|between:1,7', 'notes' => 'nullable|string|max:255',
        ], [], ['employee_ids' => 'karyawan', 'date_from' => 'dari tanggal', 'date_to' => 'sampai tanggal']);
        $from = Carbon::parse($v['date_from']);
        $to = Carbon::parse($v['date_to']);
        if ($from->diffInDays($to) > 62) {
            throw ValidationException::withMessages(['date_to' => 'Rentang jadwal maksimal 2 bulan sekali simpan.']);
        }
        $weekdays = array_map('intval', $v['weekdays'] ?? []);
        $count = 0;
        DB::transaction(function () use ($v, $from, $to, $weekdays, &$count) {
            for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
                if ($weekdays && ! in_array($date->dayOfWeekIso, $weekdays, true)) {
                    continue;
                }
                foreach ($v['employee_ids'] as $employeeId) {
                    $exists = ShiftSchedule::where('shift_id', $v['shift_id'])->where('employee_id', $employeeId)->whereDate('date', $date)->exists();
                    if (! $exists) {
                        ShiftSchedule::create(['date' => $date->toDateString(), 'shift_id' => $v['shift_id'], 'employee_id' => $employeeId, 'notes' => $v['notes'] ?? null]);
                        $count++;
                    }
                }
            }
        });

        return redirect()->route('shifts.index', ['minggu' => $from->toDateString()])->with('success', "$count jadwal ditambahkan.");
    }

    public function destroySchedule(ShiftSchedule $schedule): RedirectResponse
    {
        $schedule->delete();

        return back()->with('success', 'Jadwal dihapus.');
    }

    /** @return array{name: string, start_time: string, end_time: string} */
    private function validatedShift(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:50', 'start_time' => 'required|date_format:H:i', 'end_time' => 'required|date_format:H:i|different:start_time',
        ], [], ['start_time' => 'jam mulai', 'end_time' => 'jam selesai']);
    }
}
