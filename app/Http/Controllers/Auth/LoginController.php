<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Usernames;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    /** Maksimal 5 kali gagal per 15 menit untuk kombinasi username + IP. */
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 15 * 60;

    public function show(Request $request): Response
    {
        self::rememberReturnPath($request);

        return Inertia::render('Auth/Masuk', ['mode' => 'masuk']);
    }

    /**
     * `?kembali=/produk/...` dari tombol pengunjung (upvote, wishlist, klaim) saat belum masuk:
     * setelah masuk/daftar, pengguna kembali ke halaman itu. Hanya path di situs ini
     * (diawali satu "/"), supaya tautan ini tidak bisa dipakai untuk mengarahkan ke situs lain.
     */
    public static function rememberReturnPath(Request $request): void
    {
        $path = $request->query('kembali');
        if (! is_string($path) || strlen($path) > 512 || ! preg_match('#^/(?![/\\\\])[^\\\\\s]*$#', $path)
            || preg_match('#^/(masuk|daftar|keluar)(?![^/?])#', $path)) {
            return;
        }
        $request->session()->put('url.intended', url($path));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:'.Usernames::MAX_INPUT],
            'password' => ['required', 'string', 'max:200'],
        ]);
        // Normalisasi SAMA dengan saat akun dibuat, lalu dicocokkan ke username_key (huruf kecil).
        $username = Usernames::key(Usernames::normalize($data['username']));
        $key = 'login:'.$username.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            throw ValidationException::withMessages([
                'username' => "Terlalu banyak percobaan. Coba lagi dalam {$minutes} menit.",
            ]);
        }

        if ($username === '' || ! Auth::attempt(['username_key' => $username, 'password' => $data['password']])) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
            // Pesan sama untuk username salah atau password salah.
            throw ValidationException::withMessages(['username' => 'Username atau password salah.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        /** @var User $user */
        $user = $request->user();

        return redirect()->intended(match ($user->profile()->role) {
            'seller' => '/penjual',
            'admin', 'coordinator' => '/admin',
            default => '/',
        });
    }
}
