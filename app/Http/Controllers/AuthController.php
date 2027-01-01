<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\WhatsAppService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    // Salah password sebanyak ini dalam 1 menit = harus menunggu dulu.
    private const MAX_LOGIN_ATTEMPTS = 5;

    // Batas percobaan gagal per IP (mencegah password spraying ke banyak email).
    private const MAX_IP_LOGIN_ATTEMPTS = 20;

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
            'email' => 'required|email|max:150',
            'password' => 'required|string|max:255',
        ]);

        // Dibatasi per email + alamat IP dan juga per IP untuk mencegah credential stuffing.
        $limitKey = 'login:'.Str::lower($credentials['email']).'|'.$request->ip();
        $ipLimitKey = 'login-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limitKey, self::MAX_LOGIN_ATTEMPTS)
            || RateLimiter::tooManyAttempts($ipLimitKey, self::MAX_IP_LOGIN_ATTEMPTS)) {
            $seconds = max(RateLimiter::availableIn($limitKey), RateLimiter::availableIn($ipLimitKey));
            Log::warning('audit.login_throttled', ['ip' => $request->ip()]);

            return back()
                ->withErrors(['email' => 'Terlalu banyak percobaan login. Coba lagi dalam '.$seconds.' detik.'])
                ->onlyInput('email');
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::clear($limitKey);
            $request->session()->regenerate();

            // Kalau tadi klik "Booking" sebelum login, kembalikan ke halaman booking.
            return redirect()->intended(self::homeFor(Auth::user()))
                ->with('success', 'Selamat datang, '.Auth::user()->name.'!');
        }

        RateLimiter::hit($limitKey, 60);
        RateLimiter::hit($ipLimitKey, 60);
        Log::info('audit.login_failed', ['ip' => $request->ip()]);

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
            'phone' => ['required', 'string', 'max:20', WhatsAppService::validationRule()],
            'password' => 'required|string|min:8|max:72|confirmed',
        ], [
            'email.unique' => 'Email ini sudah terdaftar. Silakan login.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.max' => 'Password maksimal 72 karakter.',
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

    public function forgot(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email|max:150']);
        try {
            Password::sendResetLink($credentials);
        } catch (\Throwable $e) {
            report($e);
        }

        return back()->with('success', 'Jika akun terdaftar, periksa email untuk tautan pengaturan ulang password.');
    }

    public function reset(Request $request)
    {
        $data = $request->validate(['token' => 'required|string', 'email' => 'required|email', 'password' => 'required|string|min:8|max:72|confirmed']);
        $result = Password::reset($data, function ($user, $password) {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();
            if (config('session.driver') === 'database') {
                DB::table(config('session.table'))->where('user_id', $user->id)->delete();
            }
            event(new PasswordReset($user));
        });
        if ($result !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'Email atau tautan tidak valid. Minta tautan baru.']);
        }

        return redirect()->route('login')->with('success', 'Password telah diperbarui. Silakan masuk.');
    }
}
