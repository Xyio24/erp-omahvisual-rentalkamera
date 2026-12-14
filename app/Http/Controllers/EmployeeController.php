<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeeAdvance;
use App\Services\PayrollService;
use Illuminate\Http\Request;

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
        return view('employees.form', ['title' => 'Karyawan Baru', 'employee' => new Employee]);
    }

    public function store(Request $request)
    {
        $employee = Employee::create($this->validated($request));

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
        return view('employees.form', ['title' => 'Ubah Karyawan', 'employee' => $employee]);
    }

    public function update(Request $request, Employee $employee)
    {
        $employee->update($this->validated($request));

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

    private function validated(Request $request): array
    {
        $data = $request->validate([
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
