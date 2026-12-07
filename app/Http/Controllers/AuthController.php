<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            if (Auth::user()->role === 'admin') {
                return redirect('/admin');
            }
            return redirect('/');
        }

        return view('auth.login');
    }

    public function processLogin(Request $request): RedirectResponse
    {
        $email    = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');

        if ($email === '' || $password === '') {
            return back()->with('error', 'Email dan password wajib diisi.');
        }

        $user = User::where('email', $email)->first();
        if (!$user || !Hash::check($password, $user->password)) {
            return back()->with('error', 'Email atau password salah.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        if ($user->role === 'admin') {
            return redirect('/admin');
        }

        return redirect('/');
    }

    public function showAdminLogin(): View|RedirectResponse
    {
        if (Auth::check() && Auth::user()->role === 'admin') {
            return redirect('/admin');
        }

        if (Auth::check()) {
            return redirect('/');
        }

        return view('auth.login-admin');
    }

    public function processAdminLogin(Request $request): RedirectResponse
    {
        $email    = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');

        if ($email === '' || $password === '') {
            return back()->with('error', 'Email dan password wajib diisi.');
        }

        $user = User::where('email', $email)->first();
        if (!$user || $user->role !== 'admin' || !Hash::check($password, $user->password)) {
            return back()->with('error', 'Email/password salah, atau akun bukan admin.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/admin');
    }

    public function showRegister(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect('/');
        }

        return view('auth.register');
    }

    public function processRegister(Request $request): RedirectResponse
    {
        $name            = trim((string) $request->input('name', ''));
        $email           = trim((string) $request->input('email', ''));
        $password        = (string) $request->input('password', '');
        $confirmPassword = (string) $request->input('confirm_password', '');

        if ($name === '' || $email === '' || $password === '' || $confirmPassword === '') {
            return back()->with('error', 'Semua kolom wajib diisi.');
        }

        if (strlen($name) > 100) {
            return back()->with('error', 'Nama maksimal 100 karakter.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
            return back()->with('error', 'Format email tidak valid.');
        }

        if (strlen($password) < 8) {
            return back()->with('error', 'Password minimal 8 karakter.');
        }

        if ($password !== $confirmPassword) {
            return back()->with('error', 'Konfirmasi password tidak cocok.');
        }

        if (User::where('email', $email)->exists()) {
            return back()->with('error', 'Email sudah terdaftar.');
        }

        User::create([
            'name'     => $name,
            'email'    => $email,
            'password' => Hash::make($password),
            'role'     => 'customer',
        ]);

        return redirect('/login')->with('success', 'Registrasi berhasil! Silakan login.');
    }

    public function showProfile(): View
    {
        return view('auth.profile');
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $name = trim((string) $request->input('name', ''));

        if ($name === '' || strlen($name) > 100) {
            return redirect('/profile')->with('error', 'Nama tidak valid (maks 100 karakter).');
        }

        $user = Auth::user();
        $user->update(['name' => $name]);

        return redirect('/profile')->with('success', 'Profil berhasil diperbarui.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
