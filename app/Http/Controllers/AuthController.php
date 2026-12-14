<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin(Request $request): View
    {
        $view = view('auth.login');
        if ($request->session()->pull(EnsureUserIsActive::SESSION_FLAG)) {
            $view->withErrors(['email' => EnsureUserIsActive::MESSAGE]);
        }

        return $view;
    }

    public function login(Request $request)
    {
        $cred = $request->validate(['email' => 'required|email', 'password' => 'required']);
        if (Auth::attempt($cred + ['is_active' => true], $request->boolean('remember'))) {
            $request->session()->regenerate();

            return redirect()->intended(route('dashboard'));
        }

        return back()->withErrors(['email' => 'Email atau password salah.'])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
