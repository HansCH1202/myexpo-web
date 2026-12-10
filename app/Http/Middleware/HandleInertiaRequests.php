<?php

namespace App\Http\Middleware;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Data yang dikirim ke SEMUA halaman. Ingat: semua yang dikirim lewat Inertia
 * terbaca di browser (ada di HTML halaman). Jangan menambahkan data rahasia,
 * hash, token QR, atau kunci jawaban kuis di sini maupun di props halaman.
 */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user?->profile()->toClient(),
                'mustChangePassword' => (bool) $user?->must_change_password,
            ],
            // Pesan singkat dari redirect (->with('success'|'error', ...)), tampil sebagai toast.
            'notice' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'turnstileSiteKey' => config('services.turnstile.site_key'),
        ];
    }
}
