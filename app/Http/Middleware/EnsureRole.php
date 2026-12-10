<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemeriksaan peran di tingkat route, mis. `->middleware('role:seller')`.
 *
 * INI BUKAN SATU-SATUNYA PENGAMAN. Setiap controller tetap memeriksa hak atas
 * data yang disentuhnya (mis. bisnis milik penjual itu), dan database tetap
 * memeriksa lewat RLS/fungsi. Lihat KEAMANAN.md.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('login'));
        }
        if (! $user->hasRole(...$roles)) {
            abort(403, 'Halaman ini bukan untuk akunmu.');
        }

        return $next($request);
    }
}
