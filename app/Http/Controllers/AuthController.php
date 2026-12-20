<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    // Ke mana user diarahkan setelah login, sesuai role-nya.
    public static function homeFor(User $user): string
    {
        return $user->isInternal() ? route('admin.dashboard') : route('customer.dashboard');
    }

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            // Kalau tadi klik "Booking" sebelum login, kembalikan ke halaman booking.
            return redirect()->intended(self::homeFor(Auth::user()))
                ->with('success', 'Selamat datang, ' . Auth::user()->name . '!');
        }

        return back()
            ->withErrors(['email' => 'Email atau password salah.'])
            ->onlyInput('email');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    // Pendaftaran publik SELALU menjadi customer. Akun pemilik & staf dibuat pemilik di menu Akun.
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:150|unique:users,email',
            'phone' => ['required', 'regex:/^[0-9+\-\s]{9,20}$/'],
            'password' => 'required|string|min:6|confirmed',
        ], [
            'phone.regex' => 'Nomor WhatsApp tidak valid. Contoh: 081234567890',
            'email.unique' => 'Email ini sudah terdaftar. Silakan login.',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'password' => $data['password'], // otomatis di-hash (lihat casts di model User)
            'role' => 'customer',
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended(route('customer.dashboard'))
            ->with('success', 'Akun berhasil dibuat. Yuk booking treatment pertamamu!');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
