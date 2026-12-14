<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengguna yang dinonaktifkan owner langsung dikeluarkan pada permintaan berikutnya, di halaman mana pun,
 * termasuk yang masih login di perangkat lain atau memakai "Ingat saya" (token ingat-saya ikut diganti).
 *
 * Penanda di session (bukan flash) memastikan halaman login tetap menjelaskan sebabnya, walau permintaan
 * pertama sesudah dinonaktifkan adalah pencarian latar belakang (api/*) dan pengguna baru tiba di halaman
 * login lewat pengalihan middleware auth.
 */
class EnsureUserIsActive
{
    public const MESSAGE = 'Akun Anda sudah dinonaktifkan. Hubungi owner.';

    public const SESSION_FLAG = 'account_deactivated';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->is_active) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->put(self::SESSION_FLAG, true);

        if ($request->expectsJson() || $request->is('api/*')) {
            abort(401, self::MESSAGE);
        }

        return redirect()->route('login');
    }
}
