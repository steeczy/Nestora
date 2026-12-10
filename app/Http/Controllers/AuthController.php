<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatusUser;
use App\Http\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Autentikasi sesuai SRS §4.1 FR-01.
 *
 * Hanya akun berstatus Aktif yang boleh memperoleh sesi (FR-05: akun baru aktif
 * setelah proses aktivasi). Pemeriksaan status dilakukan sebelum Auth::login(),
 * sehingga akun nonaktif tidak pernah memiliki sesi autentikasi.
 *
 * Pesan kegagalan sengaja sama untuk semua penyebab — kredensial salah maupun
 * akun belum aktif — agar respons login tidak membocorkan status akun atau
 * informasi sensitif (§5.1.2.3j).
 */
class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $key = 'login:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        $credentials = $request->only('email', 'password');

        // Validasi kredensial tanpa membuat sesi.
        if (! Auth::validate($credentials)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $user = Auth::getLastAttempted();

        // Status nonaktif diperlakukan sama dengan kredensial salah.
        if ($user->status?->value !== StatusUser::Aktif->value) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        Auth::login($user, $request->boolean('remember'));
        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(self::homeFor($user->role));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Halaman utama per role (FR-01d).
     *
     * Pemetaan eksplisit: setiap role punya area sendiri. Role yang tidak
     * dikenal jatuh ke landing publik.
     */
    public static function homeFor(?Role $role): string
    {
        return match ($role) {
            Role::Pengelola => route('pengelola.dashboard'),
            Role::Penghuni => route('penghuni.dashboard'),
            null => route('beranda'),
        };
    }
}
