<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    // Salah password sebanyak ini dalam 1 menit = harus menunggu dulu.
    private const MAX_LOGIN_ATTEMPTS = 5;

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

        // Dibatasi per email + alamat IP, supaya password tidak bisa ditebak terus-menerus.
        $limitKey = 'login:' . Str::lower($credentials['email']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_LOGIN_ATTEMPTS)) {
            return back()
                ->withErrors(['email' => 'Terlalu banyak percobaan login. Coba lagi dalam ' . RateLimiter::availableIn($limitKey) . ' detik.'])
                ->onlyInput('email');
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::clear($limitKey);
            $request->session()->regenerate();

            // Kalau tadi klik "Booking" sebelum login, kembalikan ke halaman booking.
            return redirect()->intended(self::homeFor(Auth::user()))
                ->with('success', 'Selamat datang, ' . Auth::user()->name . '!');
        }

        RateLimiter::hit($limitKey, 60);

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
            'phone' => WhatsAppService::normalize($data['phone']),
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
