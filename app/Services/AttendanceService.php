<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\ShiftSchedule;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Absensi staf: tombol Masuk/Pulang, koreksi admin, rekap bulanan,
 * dan usulan potongan gaji (telat & tidak hadir) untuk draft penggajian.
 */
class AttendanceService
{
    public function __construct(private TeamPolicy $policy) {}

    public function employeeFor(User $user): Employee
    {
        $employee = $user->employee;
        if (! $employee || ! $employee->is_active) {
            throw ValidationException::withMessages(['attendance' => 'Akun Anda belum ditautkan ke data karyawan aktif. Minta admin keuangan menautkannya di menu Karyawan.']);
        }

        return $employee;
    }

    public function clockIn(Employee $employee, ?CarbonInterface $at = null): Attendance
    {
        $at = Carbon::instance($at ?? now());
        $existing = Attendance::where('employee_id', $employee->id)->whereDate('date', $at->toDateString())->first();
        if ($existing) {
            throw ValidationException::withMessages(['attendance' => $existing->clock_in
                ? 'Anda sudah absen masuk hari ini pukul '.$existing->clock_in->format('H:i').'.'
                : 'Kehadiran hari ini sudah dicatat admin ('.Attendance::STATUSES[$existing->status].').']);
        }
        $late = $this->lateMinutes($employee, $at);

        return Attendance::create([
            'employee_id' => $employee->id, 'date' => $at->toDateString(), 'clock_in' => $at,
            'late_minutes' => $late, 'status' => $late > 0 ? 'telat' : 'hadir',
        ]);
    }

    public function clockOut(Employee $employee, ?CarbonInterface $at = null): Attendance
    {
        $at = Carbon::instance($at ?? now());
        $open = Attendance::where('employee_id', $employee->id)->whereNotNull('clock_in')->whereNull('clock_out')
            ->whereDate('date', '>=', $at->copy()->subDay()->toDateString())->latest('date')->first();
        if (! $open) {
            throw ValidationException::withMessages(['attendance' => 'Belum ada absen masuk yang bisa ditutup.']);
        }
        $open->update(['clock_out' => $at]);

        return $open;
    }

    /**
     * Koreksi oleh admin. Bila jam masuk diisi dan status hadir/telat, keterlambatan dihitung ulang dari jadwal.
     *
     * @param  array{date: string, status: string, clock_in?: ?string, clock_out?: ?string, notes?: ?string}  $data
     */
    public function correct(Employee $employee, array $data, User $admin): Attendance
    {
        $date = Carbon::parse($data['date'])->toDateString();
        $clockIn = ! empty($data['clock_in']) ? Carbon::parse("$date {$data['clock_in']}") : null;
        $clockOut = ! empty($data['clock_out']) ? Carbon::parse("$date {$data['clock_out']}") : null;
        if ($clockIn && $clockOut && $clockOut->lt($clockIn)) {
            $clockOut->addDay();
        }
        $status = $data['status'];
        $late = 0;
        if (in_array($status, ['hadir', 'telat'], true)) {
            if (! $clockIn) {
                throw ValidationException::withMessages(['clock_in' => 'Jam masuk wajib diisi untuk status Hadir/Telat.']);
            }
            $late = $this->lateMinutes($employee, $clockIn);
            $status = $late > 0 ? 'telat' : 'hadir';
        }

        $row = Attendance::where('employee_id', $employee->id)->whereDate('date', $date)->first()
            ?? new Attendance(['employee_id' => $employee->id, 'date' => $date]);
        $row->fill([
            'clock_in' => $clockIn, 'clock_out' => $clockOut, 'late_minutes' => $late, 'status' => $status,
            'notes' => $data['notes'] ?? null, 'corrected_by' => $admin->id,
        ])->save();

        return $row;
    }

    /** Menit telat terhadap shift terjadwal paling awal pada tanggal itu, setelah toleransi. 0 bila tidak terjadwal. */
    public function lateMinutes(Employee $employee, CarbonInterface $clockIn): int
    {
        $schedule = ShiftSchedule::with('shift')->where('employee_id', $employee->id)
            ->whereDate('date', $clockIn->toDateString())->get()
            ->sortBy(fn (ShiftSchedule $s) => $s->shift->start_time)->first();
        if (! $schedule) {
            return 0;
        }
        $late = (int) floor($schedule->shift->startsOn($schedule->date)->diffInMinutes($clockIn, false));

        return $late > $this->policy->lateGraceMinutes() ? $late : 0;
    }

    /**
     * Rekap per karyawan aktif untuk rentang tanggal. Hari terjadwal yang sudah lewat tanpa catatan kehadiran dihitung tidak hadir.
     *
     * @return Collection<int, array{employee: Employee, hadir: int, telat: int, late_minutes: int, izin: int, sakit: int, alpa: int, deduction: float}>
     */
    public function recap(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $from = Carbon::instance($from)->startOfDay();
        $to = Carbon::instance($to)->startOfDay();
        $lastPastDay = min($to, today()->subDay());
        $attendances = Attendance::whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->groupBy('employee_id');
        $schedules = ShiftSchedule::whereBetween('date', [$from->toDateString(), $lastPastDay->toDateString()])->get()->groupBy('employee_id');

        return Employee::where('is_active', true)->orderBy('name')->get()->map(function (Employee $employee) use ($attendances, $schedules) {
            $rows = $attendances->get($employee->id, collect());
            $recordedDates = $rows->map(fn (Attendance $a) => $a->date->toDateString())->all();
            $missing = $schedules->get($employee->id, collect())
                ->map(fn (ShiftSchedule $s) => $s->date->toDateString())->unique()
                ->reject(fn (string $date) => in_array($date, $recordedDates, true))->count();
            $counts = $rows->countBy('status');
            $telat = (int) ($counts['telat'] ?? 0);
            $alpa = (int) ($counts['alpa'] ?? 0) + $missing;

            return [
                'employee' => $employee,
                'hadir' => (int) ($counts['hadir'] ?? 0) + $telat,
                'telat' => $telat,
                'late_minutes' => (int) $rows->sum('late_minutes'),
                'izin' => (int) ($counts['izin'] ?? 0),
                'sakit' => (int) ($counts['sakit'] ?? 0),
                'alpa' => $alpa,
                'deduction' => $telat * $this->policy->latePenalty() + $alpa * $this->policy->absentPenalty(),
            ];
        });
    }
}
