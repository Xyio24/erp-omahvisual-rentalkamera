<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Akun member katalog. Login dengan nomor WhatsApp + password.
 * Nomor yang sudah tercatat sebagai pelanggan (tanpa akun) tidak bisa didaftarkan sendiri:
 * admin mengirim link aktivasi lewat WhatsApp, agar riwayat sewa tidak bisa diambil alih orang lain.
 */
class MemberAuthController extends Controller
{
    public function showLogin(): View
    {
        return view('member.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $v = $request->validate(['phone' => 'required|string|max:30', 'password' => 'required|string']);
        $customer = Customer::wherePhone($v['phone'])->whereNotNull('password')->first();
        if (! $customer || ! Auth::guard('customer')->attempt(['id' => $customer->id, 'password' => $v['password']], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp atau password salah.']);
        }
        $request->session()->regenerate();
        $customer->update(['last_login_at' => now()]);

        return redirect()->intended(route('member.account'));
    }

    public function showRegister(): View
    {
        return view('member.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $v = $request->validate([
            'name' => 'required|string|max:255', 'phone' => 'required|string|min:9|max:30',
            'email' => 'nullable|email|max:255', 'password' => ['required', 'confirmed', Password::min(8)],
        ], [], ['phone' => 'nomor WhatsApp']);
        $variants = Customer::phoneVariants($v['phone']);
        if (! $variants) {
            throw ValidationException::withMessages(['phone' => 'Nomor WhatsApp tidak valid.']);
        }
        $existing = Customer::wherePhone($v['phone'])->orderByRaw('password is null')->first();
        if ($existing?->hasAccount()) {
            throw ValidationException::withMessages(['phone' => 'Nomor ini sudah punya akun. Silakan masuk.']);
        }
        if ($existing) {
            throw ValidationException::withMessages(['phone' => 'Nomor ini sudah tercatat sebagai pelanggan Omah Visual. Hubungi admin via WhatsApp untuk mendapatkan link aktivasi akun.']);
        }
        $customer = Customer::create([
            'name' => $v['name'], 'phone' => Customer::normalizePhone($v['phone']), 'email' => $v['email'] ?? null,
            'password' => $v['password'], 'source' => 'katalog', 'segment' => 'umum', 'last_login_at' => now(),
        ]);
        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect()->intended(route('member.account'))->with('success', 'Akun dibuat. Selamat datang!');
    }

    /** Halaman dari link aktivasi (signed URL) yang dikirim admin: pelanggan lama membuat / mengganti password. */
    public function showActivate(Customer $customer): View
    {
        return view('member.activate', ['customer' => $customer]);
    }

    public function activate(Request $request, Customer $customer): RedirectResponse
    {
        $v = $request->validate(['password' => ['required', 'confirmed', Password::min(8)]]);
        $customer->update(['password' => $v['password'], 'last_login_at' => now()]);
        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect()->route('member.account')->with('success', 'Password disimpan. Akun Anda aktif.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('catalog.index');
    }
}
