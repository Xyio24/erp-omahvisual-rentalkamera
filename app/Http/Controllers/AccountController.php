<?php

namespace App\Http\Controllers;

use App\Models\Account;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function index()
    {
        return view('accounts.index', ['title' => 'Daftar Akun', 'accounts' => Account::withCount('lines')->orderBy('code')->get()->groupBy('group')]);
    }

    public function create()
    {
        return view('accounts.form', ['title' => 'Akun Baru', 'account' => new Account(['is_active' => true, 'normal_balance' => 'D'])]);
    }

    public function store(Request $request)
    {
        Account::create($this->validated($request));

        return redirect()->route('accounts.index')->with('success', 'Akun ditambahkan.');
    }

    public function edit(Account $account)
    {
        return view('accounts.form', ['title' => 'Ubah Akun', 'account' => $account]);
    }

    public function update(Request $request, Account $account)
    {
        $data = $this->validated($request, $account);
        if ($account->lines()->exists() && $data['code'] !== $account->code && in_array($account->code, config('erp.accounts'))) {
            return back()->withErrors(['code' => 'Kode akun ini dipakai jurnal otomatis (config/erp.php). Ubah konfigurasi dulu.']);
        }
        $account->update($data);

        return redirect()->route('accounts.index')->with('success', 'Akun diperbarui.');
    }

    private function validated(Request $request, ?Account $account = null): array
    {
        $data = $request->validate([
            'code' => 'required|string|max:10|unique:accounts,code'.($account ? ','.$account->id : ''),
            'name' => 'required|string|max:255', 'type' => 'required|in:'.implode(',', array_keys(Account::TYPES)),
            'group' => 'required|in:'.implode(',', Account::GROUPS), 'normal_balance' => 'required|in:D,K',
            'description' => 'nullable|string|max:255',
        ]);
        $data['is_cash'] = $request->boolean('is_cash');
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
