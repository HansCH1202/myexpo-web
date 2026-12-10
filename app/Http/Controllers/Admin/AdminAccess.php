<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Pengecekan ulang peran di controller admin, di samping middleware route.
 * Middleware saja tidak cukup (lihat KEAMANAN.md, aturan 3).
 */
final class AdminAccess
{
    /** Hanya admin (aksi ubah). Koordinator, penjual, pengunjung ditolak 403. */
    public static function admin(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasRole('admin')) {
            abort(403, 'Akun koordinator hanya bisa melihat, tidak mengubah.');
        }

        return $user;
    }

    /** Admin atau koordinator (halaman lihat). */
    public static function staff(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasRole('admin', 'coordinator')) {
            abort(403, 'Halaman ini bukan untuk akunmu.');
        }

        return $user;
    }
}
