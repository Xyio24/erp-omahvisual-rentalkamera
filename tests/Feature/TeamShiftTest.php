<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\ChecklistRun;
use App\Models\ChecklistTemplate;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Period;
use App\Models\Setting;
use App\Models\Shift;
use App\Models\ShiftHandover;
use App\Models\ShiftSchedule;
use App\Models\StaffTask;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Shift & tim: absensi, usulan potongan gaji, serah terima shift, tugas & checklist. Data fiktif. */
class TeamShiftTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, User> */
    private array $u = [];

    private Shift $morning;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-12-18 08:00:00');
        foreach (['owner' => 'owner', 'super' => 'super_admin', 'kasir' => 'kasir', 'cs' => 'cs', 'gudang' => 'gudang', 'akuntan' => 'akuntan'] as $k => $role) {
            $this->u[$k] = User::create(['name' => "Uji $k", 'email' => "$k@contoh.test", 'password' => 'x-password', 'role' => $role]);
        }
        $this->morning = Shift::create(['name' => 'Pagi', 'start_time' => '08:00', 'end_time' => '16:00']);
    }

    private function employee(User $user, array $extra = []): Employee
    {
        return Employee::create($extra + ['user_id' => $user->id, 'name' => $user->name, 'base_salary' => 3000000]);
    }

    private function schedule(Employee $employee, string $date): void
    {
        ShiftSchedule::create(['date' => $date, 'shift_id' => $this->morning->id, 'employee_id' => $employee->id]);
    }

    public function test_clock_in_marks_late_only_beyond_grace_and_clock_out_closes_it(): void
    {
        $employee = $this->employee($this->u['kasir']);
        $this->schedule($employee, '2026-12-18');

        Carbon::setTestNow('2026-12-18 08:09:00');
        $this->actingAs($this->u['kasir'])->post(route('attendance.clock-in'))->assertSessionHasNoErrors();
        $this->assertSame('hadir', Attendance::first()->status);

        $this->post(route('attendance.clock-in'))->assertSessionHasErrors('attendance');

        Carbon::setTestNow('2026-12-18 16:05:00');
        $this->post(route('attendance.clock-out'))->assertSessionHasNoErrors();
        $this->assertSame('16:05', Attendance::first()->clock_out->format('H:i'));

        $late = $this->employee($this->u['cs']);
        $this->schedule($late, '2026-12-18');
        Carbon::setTestNow('2026-12-18 08:25:00');
        $this->actingAs($this->u['cs'])->post(route('attendance.clock-in'));
        $row = Attendance::where('employee_id', $late->id)->first();
        $this->assertSame(['telat', 25], [$row->status, $row->late_minutes]);
    }

    public function test_user_without_linked_employee_cannot_clock_in(): void
    {
        $this->actingAs($this->u['gudang'])->post(route('attendance.clock-in'))->assertSessionHasErrors('attendance');
        $this->assertSame(0, Attendance::count());
    }

    public function test_payroll_draft_suggests_deduction_for_late_and_missed_scheduled_days(): void
    {
        Setting::put(['team_late_penalty' => 20000, 'team_absent_penalty' => 100000]);
        $employee = $this->employee($this->u['kasir']);
        foreach (['2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04'] as $date) {
            $this->schedule($employee, $date);
        }
        Attendance::create(['employee_id' => $employee->id, 'date' => '2026-12-01', 'clock_in' => '2026-12-01 08:00', 'status' => 'hadir']);
        Attendance::create(['employee_id' => $employee->id, 'date' => '2026-12-02', 'clock_in' => '2026-12-02 08:40', 'status' => 'telat', 'late_minutes' => 40]);
        Attendance::create(['employee_id' => $employee->id, 'date' => '2026-12-03', 'status' => 'sakit']);
        // 2026-12-04 terjadwal tanpa absen = tidak hadir; jadwal setelah hari ini belum dihitung
        $this->schedule($employee, '2026-12-20');

        $period = Period::forDate('2026-12-01');
        $this->actingAs($this->u['akuntan'])->post(route('payrolls.store'), ['period_id' => $period->id])->assertSessionHasNoErrors();

        $item = Payroll::first()->items()->first();
        $this->assertEquals(120000, (float) $item->other_deduction);
        $this->assertStringContainsString('1x telat, 1x tidak hadir', $item->notes);
    }

    public function test_scheduling_a_range_skips_days_already_scheduled(): void
    {
        $employee = $this->employee($this->u['kasir']);
        $payload = ['shift_id' => $this->morning->id, 'employee_ids' => [$employee->id], 'date_from' => '2026-12-21', 'date_to' => '2026-12-27', 'weekdays' => [1, 3, 5]];

        $this->actingAs($this->u['super'])->post(route('shift-schedules.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('shift-schedules.store'), $payload)->assertSessionHasNoErrors();

        $this->assertSame(['2026-12-21', '2026-12-23', '2026-12-25'], ShiftSchedule::orderBy('date')->get()->map(fn ($s) => $s->date->toDateString())->all());
        $this->actingAs($this->u['kasir'])->post(route('shift-schedules.store'), $payload)->assertForbidden();
    }

    public function test_admin_correction_recomputes_lateness_from_schedule(): void
    {
        $employee = $this->employee($this->u['kasir']);
        $this->schedule($employee, '2026-12-17');

        $this->actingAs($this->u['super'])->post(route('attendance.correct'), [
            'employee_id' => $employee->id, 'date' => '2026-12-17', 'status' => 'hadir', 'clock_in' => '08:30', 'clock_out' => '16:00', 'notes' => 'Lupa absen',
        ])->assertSessionHasNoErrors();

        $this->post(route('attendance.correct'), [
            'employee_id' => $employee->id, 'date' => '2026-12-17', 'status' => 'hadir', 'clock_in' => '08:30', 'clock_out' => '16:00', 'notes' => 'Lupa absen',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Attendance::count());
        $row = Attendance::first();
        $this->assertSame(['telat', 30, $this->u['super']->id], [$row->status, $row->late_minutes, $row->corrected_by]);
        $this->actingAs($this->u['kasir'])->get(route('attendance.recap'))->assertForbidden();
    }

    public function test_shift_handover_compares_counted_cash_with_cash_journal_movement(): void
    {
        $journals = app(JournalService::class);
        $this->actingAs($this->u['kasir'])->post(route('shift-handovers.store'), ['counted_cash' => 0])->assertSessionHasErrors('opening_cash');

        $this->post(route('shift-handovers.store'), ['opening_cash' => 500000, 'counted_cash' => 500000])->assertSessionHasNoErrors();

        Carbon::setTestNow('2026-12-18 10:00:00');
        $journals->post('2026-12-18', 'Pelunasan sewa tunai', [['account' => 'cash', 'debit' => 300000], ['account' => 'other_income', 'credit' => 300000]]);
        $journals->post('2026-12-18', 'Beli bensin', [['account' => 'maintenance_expense', 'debit' => 50000], ['account' => 'cash', 'credit' => 50000]]);

        Carbon::setTestNow('2026-12-18 16:00:00');
        $this->actingAs($this->u['cs'])->post(route('shift-handovers.store'), ['opening_cash' => 999999, 'counted_cash' => 740000]);

        $handover = ShiftHandover::latest('id')->first();
        $this->assertEquals([500000, 300000, 50000], [(float) $handover->opening_cash, (float) $handover->cash_in, (float) $handover->cash_out]);
        $this->assertEquals(-10000, $handover->difference());

        $this->post(route('shift-handovers.receive', $handover))->assertSessionHasErrors('handover');
        $this->actingAs($this->u['gudang'])->post(route('shift-handovers.receive', $handover), ['receiver_notes' => 'OK'])->assertSessionHasNoErrors();
        $this->assertSame($this->u['gudang']->id, $handover->fresh()->received_by);
    }

    public function test_checklist_completes_when_all_items_ticked_and_keeps_its_items_after_template_edit(): void
    {
        $template = ChecklistTemplate::create(['name' => 'Buka toko', 'items' => "Nyalakan lampu\nCek CCTV"]);

        $this->actingAs($this->u['gudang'])->post(route('checklists.save', $template), ['date' => '2026-12-18', 'done' => [1, 0]]);
        $this->assertNull(ChecklistRun::first()->completed_at);

        $this->actingAs($this->u['super'])->put(route('checklist-templates.update', $template), ['name' => 'Buka toko', 'items' => "Baru\nLain\nTiga", 'is_active' => 1]);
        $this->actingAs($this->u['gudang'])->post(route('checklists.save', $template), ['date' => '2026-12-18', 'done' => [1, 1]]);

        $run = ChecklistRun::first();
        $this->assertNotNull($run->completed_at);
        $this->assertSame(['Nyalakan lampu', 'Cek CCTV'], array_column($run->items, 'label'));
    }

    public function test_only_assignee_or_manager_can_complete_tasks_and_only_manager_assigns(): void
    {
        $this->actingAs($this->u['kasir'])->post(route('staff-tasks.store'), ['title' => 'X', 'assigned_to' => $this->u['gudang']->id])->assertForbidden();

        $this->actingAs($this->u['super'])->post(route('staff-tasks.store'), ['title' => 'Bersihkan lensa', 'assigned_to' => $this->u['gudang']->id])->assertSessionHasNoErrors();
        $task = StaffTask::first();

        $this->actingAs($this->u['kasir'])->post(route('staff-tasks.complete', $task))->assertForbidden();
        $this->actingAs($this->u['gudang'])->post(route('staff-tasks.complete', $task), ['completion_notes' => 'Beres'])->assertSessionHasNoErrors();
        $this->assertSame('selesai', $task->fresh()->status);
    }

    public function test_team_pages_render(): void
    {
        $employee = $this->employee($this->u['kasir']);
        $this->schedule($employee, '2026-12-18');
        ChecklistTemplate::create(['name' => 'Tutup toko', 'items' => 'Kunci pintu']);

        foreach (['attendance.index', 'shifts.index', 'staff-tasks.index', 'shift-handovers.index'] as $route) {
            $this->actingAs($this->u['kasir'])->get(route($route))->assertOk();
        }
        foreach (['attendance.recap', 'shifts.index', 'staff-tasks.index'] as $route) {
            $this->actingAs($this->u['owner'])->get(route($route))->assertOk();
        }
        $this->actingAs($this->u['akuntan'])->get(route('employees.edit', $employee))->assertOk()->assertSee('Akun login');
    }
}
