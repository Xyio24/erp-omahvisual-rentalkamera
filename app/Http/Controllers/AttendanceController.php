<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\ShiftSchedule;
use App\Services\AttendanceService;
use App\Services\TeamPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Absensi: tombol Masuk/Pulang untuk semua staf, rekap & koreksi untuk admin. */
class AttendanceController extends Controller
{
    public function __construct(private AttendanceService $attendance) {}

    public function index(Request $request): View
    {
        $employee = $request->user()->employee;

        return view('attendance.index', [
            'title' => 'Absensi',
            'employee' => $employee,
            'today' => $employee ? Attendance::where('employee_id', $employee->id)->whereDate('date', today())->first() : null,
            'mySchedules' => $employee ? ShiftSchedule::with('shift')->where('employee_id', $employee->id)
                ->whereBetween('date', [today()->toDateString(), today()->addDays(6)->toDateString()])->orderBy('date')->get() : collect(),
            'history' => $employee ? Attendance::where('employee_id', $employee->id)->latest('date')->limit(14)->get() : collect(),
            'teamToday' => ShiftSchedule::with(['shift', 'employee'])->whereDate('date', today())->get()->sortBy(fn ($s) => $s->shift->start_time),
            'teamAttendance' => Attendance::whereDate('date', today())->get()->keyBy('employee_id'),
        ]);
    }

    public function clockIn(Request $request): RedirectResponse
    {
        $row = $this->attendance->clockIn($this->attendance->employeeFor($request->user()));

        return back()->with('success', 'Absen masuk '.$row->clock_in->format('H:i').($row->late_minutes ? " (telat {$row->late_minutes} menit)." : '.'));
    }

    public function clockOut(Request $request): RedirectResponse
    {
        $row = $this->attendance->clockOut($this->attendance->employeeFor($request->user()));

        return back()->with('success', 'Absen pulang '.$row->clock_out->format('H:i').'.');
    }

    public function recap(Request $request, TeamPolicy $policy): View
    {
        $month = Carbon::parse(($request->query('bulan') ?: now()->format('Y-m')).'-01');
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();

        return view('attendance.recap', [
            'title' => 'Rekap Absensi',
            'month' => $month,
            'recap' => $this->attendance->recap($from, $to),
            'rows' => Attendance::with('employee:id,name')->whereBetween('date', [$from->toDateString(), $to->toDateString()])->orderByDesc('date')->get(),
            'employees' => Employee::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'policy' => $policy->all(),
        ]);
    }

    public function correct(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'employee_id' => 'required|exists:employees,id', 'date' => 'required|date',
            'status' => 'required|in:'.implode(',', array_keys(Attendance::STATUSES)),
            'clock_in' => 'nullable|date_format:H:i', 'clock_out' => 'nullable|date_format:H:i', 'notes' => 'nullable|string|max:255',
        ], [], ['employee_id' => 'karyawan', 'clock_in' => 'jam masuk', 'clock_out' => 'jam pulang']);
        $this->attendance->correct(Employee::findOrFail($v['employee_id']), $v, $request->user());

        return back()->with('success', 'Kehadiran disimpan.');
    }

    public function updatePolicy(Request $request, TeamPolicy $policy): RedirectResponse
    {
        $policy->save($request->validate(array_fill_keys(array_keys(TeamPolicy::FIELDS), 'required|integer|min:0')));

        return back()->with('success', 'Aturan absensi disimpan.');
    }
}
