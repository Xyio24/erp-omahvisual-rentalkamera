<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function __construct(private PayrollService $service) {}

    public function index()
    {
        $employees = Employee::orderByDesc('is_active')->orderBy('name')->get();

        return view('employees.index', ['title' => 'Karyawan', 'employees' => $employees]);
    }

    public function create()
    {
        return view('employees.form', ['title' => 'Karyawan Baru', 'employee' => new Employee, 'users' => $this->linkableUsers(new Employee)]);
    }

    public function store(Request $request)
    {
        $employee = Employee::create($this->validated($request, new Employee));

        return redirect()->route('employees.show', $employee)->with('success', 'Karyawan disimpan.');
    }

    public function show(Employee $employee)
    {
        $employee->load(['advances.account', 'payrollItems.payroll.period']);

        return view('employees.show', [
            'title' => $employee->name, 'employee' => $employee,
            'outstanding' => $employee->outstandingAdvance(), 'cashAccounts' => Account::cash()->get(),
        ]);
    }

    public function edit(Employee $employee)
    {
        return view('employees.form', ['title' => 'Ubah Karyawan', 'employee' => $employee, 'users' => $this->linkableUsers($employee)]);
    }

    public function update(Request $request, Employee $employee)
    {
        $employee->update($this->validated($request, $employee));

        return redirect()->route('employees.show', $employee)->with('success', 'Data karyawan diperbarui.');
    }

    public function storeAdvance(Request $request, Employee $employee)
    {
        $v = $request->validate(['date' => 'required|date', 'amount' => 'required|numeric|min:1', 'account_id' => 'required|exists:accounts,id', 'notes' => 'nullable|string|max:255']);
        $this->service->recordAdvance($employee, (float) $v['amount'], (int) $v['account_id'], $v['date'], $v['notes'] ?? null);

        return back()->with('success', 'Kasbon dicatat & dijurnal.');
    }

    public function destroyAdvance(EmployeeAdvance $advance)
    {
        $this->service->deleteAdvance($advance);

        return back()->with('success', 'Kasbon dihapus.');
    }

    /** Akun login yang belum ditautkan ke karyawan lain. */
    private function linkableUsers(Employee $employee): Collection
    {
        return User::where('is_active', true)
            ->where(fn ($q) => $q->whereDoesntHave('employee')->when($employee->user_id, fn ($q) => $q->orWhere('id', $employee->user_id)))
            ->orderBy('name')->get(['id', 'name', 'role']);
    }

    private function validated(Request $request, Employee $employee): array
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'exists:users,id', Rule::unique('employees', 'user_id')->ignore($employee->id)],
            'name' => 'required|string|max:255', 'position' => 'nullable|string|max:255',
            'employment_type' => 'required|in:'.implode(',', array_keys(Employee::TYPES)),
            'base_salary' => 'required|numeric|min:0', 'allowance' => 'nullable|numeric|min:0',
            'phone' => 'nullable|string|max:30', 'bank_account' => 'nullable|string|max:255',
            'join_date' => 'nullable|date', 'notes' => 'nullable|string',
        ]);
        $data['allowance'] = (float) ($data['allowance'] ?? 0);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
