<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AppDb;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun PENJUAL tidak memakai sisi pengunjung (keputusan pemilik proyek, 6 Des 2026).
 *
 *  - Membuka halaman pengunjung (GET) -> diarahkan ke dashboard penjual.
 *  - Aksi pengunjung (upvote, wishlist, klaim voucher, check-in, polling) -> 403.
 *  - Pengecualian: pratinjau halaman publik bisnisnya SENDIRI (/bisnis/{slug}),
 *    dipakai tombol "Lihat halaman publik" di dashboard penjual.
 *
 * Tamu, pengunjung, admin, dan koordinator tidak terpengaruh. Aturan yang sama
 * dicek lagi di App\Services\Rules (lapis kedua), lihat KEAMANAN.md.
 */
class KeepSellersOut
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || ! $user->hasRole('seller')) {
            return $next($request);
        }

        if (! $request->isMethod('GET')) {
            abort(403, 'Akun penjual tidak bisa memakai fitur pengunjung.');
        }

        if ($request->routeIs('business') && $this->ownsBusiness($user, (string) $request->route('slug'))) {
            return $next($request);
        }

        return redirect()->route('seller.dashboard');
    }

    private function ownsBusiness(User $user, string $slug): bool
    {
        $businessId = $user->profile()->businessId;

        return $businessId !== null && AppDb::connection()->selectOne(
            'select 1 as ok from businesses where id = ? and slug = ?',
            [$businessId, $slug],
        ) !== null;
    }
}
