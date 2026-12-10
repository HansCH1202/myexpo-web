<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verifikasi Cloudflare Turnstile di server.
 * Tanpa TURNSTILE_SECRET_KEY: dilewati di lokal/tes, DITOLAK di production
 * (lebih baik pendaftaran mati daripada terbuka untuk bot).
 */
final class Turnstile
{
    public static function enabled(): bool
    {
        return filled(config('services.turnstile.secret_key'));
    }

    public static function passes(?string $token, ?string $ip): bool
    {
        if (! self::enabled()) {
            return ! app()->environment('production');
        }
        if (blank($token)) {
            return false;
        }

        try {
            $response = Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]);

            return (bool) $response->json('success');
        } catch (Throwable) {
            return false;
        }
    }
}
