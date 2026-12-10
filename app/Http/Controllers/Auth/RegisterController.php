<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Accounts;
use App\Services\Turnstile;
use App\Services\Usernames;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Daftar sendiri HANYA untuk pengunjung. Akun penjual dan panitia dibuat admin.
 */
class RegisterController extends Controller
{
    /**
     * Maksimal akun baru per IP per jam. Longgar karena ratusan HP di wifi kampus keluar lewat
     * satu IP; penjaga utama dari robot adalah Turnstile.
     */
    public const MAX_PER_IP = 100;

    public function show(Request $request): Response
    {
        LoginController::rememberReturnPath($request);

        return Inertia::render('Auth/Masuk', ['mode' => 'daftar']);
    }

    public function store(Request $request): RedirectResponse
    {
        // Pengunjung tetap aturan lama (huruf kecil/angka/_), tapi dirapikan dengan fungsi yang sama
        // dan dicek bentrok/mirip terhadap SEMUA akun (termasuk nama brand).
        $request->merge(['username' => Usernames::normalize(mb_substr((string) $request->input('username'), 0, Usernames::MAX_INPUT))]);
        $data = $request->validate([
            'username' => Usernames::rules(brand: false),
            'display_name' => ['nullable', 'string', 'max:40'],
            'password' => ['required', 'string', 'max:200', 'confirmed', Password::min(8)],
            'turnstile_token' => ['nullable', 'string', 'max:2048'],
        ], [
        ]);

        if (! Turnstile::passes($data['turnstile_token'] ?? null, $request->ip())) {
            throw ValidationException::withMessages(['username' => 'Verifikasi anti-bot gagal. Muat ulang halaman lalu coba lagi.']);
        }

        $key = 'register:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_PER_IP)) {
            throw ValidationException::withMessages(['username' => 'Terlalu banyak pendaftaran dari jaringan ini. Coba lagi sejam lagi.']);
        }
        RateLimiter::hit($key, 60 * 60);

        $user = Accounts::create(
            $data['username'],
            $data['password'],
            displayName: filled($data['display_name'] ?? null) ? trim($data['display_name']) : null,
        );

        Auth::login($user);
        $request->session()->regenerate();

        // Kembali ke halaman yang tadi meminta login (mis. check-in dari QR stan /c/AF2?t=...).
        // Akun baru selalu pengunjung, jadi tujuan di area penjual/admin diabaikan.
        $intended = (string) $request->session()->pull('url.intended', '');
        $path = '/'.ltrim((string) parse_url($intended, PHP_URL_PATH), '/');
        $target = $intended !== '' && ! preg_match('#^/(penjual|admin)(/|$)#', $path) ? $intended : '/';

        return redirect()->to($target)->with('success', 'Akun dibuat. Selamat datang!');
    }
}
