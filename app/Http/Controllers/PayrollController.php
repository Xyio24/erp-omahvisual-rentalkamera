<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Payroll;
use App\Models\Period;
use App\Services\PayrollService;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
    public function __construct(private PayrollService $service) {}

    public function index()
    {
        return view('payrolls.index', [
            'title' => 'Penggajian',
            'payrolls' => Payroll::with(['period', 'items'])->get()->sortByDesc(fn ($p) => $p->period->start_date),
            'periods' => Period::orderByDesc('year')->orderByDesc('month')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $period = Period::findOrFail($request->validate(['period_id' => 'required|exists:periods,id'])['period_id']);
        $payroll = $this->service->createDraft($period);

        return redirect()->route('payrolls.show', $payroll)->with('success', 'Draft gaji dibuat dari data karyawan aktif. Potongan lain berisi usulan dari absensi, ubah bila perlu. Periksa lalu posting.');
    }

    public function show(Payroll $payroll)
    {
        $payroll->load(['period', 'items.employee', 'paidAccount']);

        return view('payrolls.show', ['title' => 'Gaji '.$payroll->period->name, 'payroll' => $payroll, 'cashAccounts' => Account::cash()->get()]);
    }

    public function update(Request $request, Payroll $payroll)
    {
        $v = $request->validate([
            'items' => 'array', 'items.*.base_salary' => 'required|numeric|min:0', 'items.*.allowance' => 'required|numeric|min:0',
            'items.*.bonus' => 'required|numeric|min:0', 'items.*.advance_deduction' => 'required|numeric|min:0',
            'items.*.other_deduction' => 'required|numeric|min:0', 'items.*.notes' => 'nullable|string|max:255',
        ]);
        $this->service->updateItems($payroll, $v['items'] ?? []);

        return back()->with('success', 'Rincian gaji disimpan.');
    }

    public function post(Request $request, Payroll $payroll)
    {
        $this->service->post($payroll, $request->validate(['date' => 'required|date'])['date']);

        return back()->with('success', 'Gaji diposting: Beban Gaji dicatat, gaji bersih masuk Hutang Gaji.');
    }

    public function unpost(Payroll $payroll)
    {
        $this->service->unpost($payroll);

        return back()->with('success', 'Posting gaji dibatalkan.');
    }

    public function pay(Request $request, Payroll $payroll)
    {
        $v = $request->validate(['account_id' => 'required|exists:accounts,id', 'paid_at' => 'required|date']);
        $this->service->pay($payroll, (int) $v['account_id'], $v['paid_at']);

        return back()->with('success', 'Pembayaran gaji dicatat.');
    }

    public function unpay(Payroll $payroll)
    {
        $this->service->unpay($payroll);

        return back()->with('success', 'Pembayaran gaji dibatalkan.');
    }

    public function destroy(Payroll $payroll)
    {
        $this->service->delete($payroll);

        return redirect()->route('payrolls.index')->with('success', 'Draft gaji dihapus.');
    }

    public function slip(Payroll $payroll)
    {
        $payroll->load(['period', 'items.employee']);

        return view('payrolls.slip', ['payroll' => $payroll]);
    }
}
