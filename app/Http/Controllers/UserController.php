<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class UserController extends Controller
{
    public function index()
    {
        return view('users.index', ['title' => 'Pengguna', 'users' => User::orderBy('name')->get()]);
    }

    public function create()
    {
        return view('users.form', ['title' => 'Pengguna Baru', 'user' => new User(['role' => 'kasir', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'email' => 'required|email|unique:users,email',
            'role' => 'required|in:'.implode(',', array_keys(User::ROLES)), 'password' => ['required', Password::min(8)],
        ]);
        User::create($data + ['is_active' => true]);

        return redirect()->route('users.index')->with('success', 'Pengguna ditambahkan.');
    }

    public function edit(User $user)
    {
        return view('users.form', ['title' => 'Ubah Pengguna', 'user' => $user]);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255', 'email' => 'required|email|unique:users,email,'.$user->id,
            'role' => 'required|in:'.implode(',', array_keys(User::ROLES)), 'password' => ['nullable', Password::min(8)],
        ]);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $data['is_active'] = $request->boolean('is_active');
        if ($user->id === auth()->id() && (! $data['is_active'] || $data['role'] !== 'owner')) {
            return back()->withErrors(['role' => 'Anda tidak bisa menonaktifkan atau menurunkan peran akun sendiri.']);
        }
        $user->update($data);

        return redirect()->route('users.index')->with('success', 'Pengguna diperbarui.');
    }
}
