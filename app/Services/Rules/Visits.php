<?php

namespace App\Services\Rules;

use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;

/**
 * Kunjungan profil bisnis & tombol Bagikan (metrik dashboard penjual).
 *
 * - Satu orang dihitung SEKALI per bisnis per hari (WIB), walau bolak-balik membuka profil.
 * - Orang = akun yang login, atau sesi browser untuk tamu. Disimpan sebagai HMAC
 *   (kode acak satu arah), jadi penjual hanya melihat angka, bukan siapa.
 * - Penjual, admin, dan koordinator tidak dihitung (supaya uji coba panitia tidak menggelembungkan angka).
 * - Hanya bisnis yang tampil ke publik.
 */
final class Visits
{
    /** Asal kunjungan yang dikenal (nilai lain diabaikan). */
    public const SOURCES = ['profil', 'produk', 'postingan', 'instagram', 'whatsapp'];

    /** Asal tombol Bagikan. */
    public const SHARE_SOURCES = ['profil', 'produk', 'postingan'];

    /**
     * Catat kunjungan profil. Mengembalikan true bila tercatat sebagai kunjungan baru hari ini.
     */
    public static function recordView(ConnectionInterface $db, string $slug, string $visitor, ?string $source): bool
    {
        $businessId = self::countableBusiness($db, $slug);
        if ($businessId === null) {
            return false;
        }
        $source = in_array($source, self::SOURCES, true) ? $source : null;

        return $db->affectingStatement(
            'insert ignore into profile_views (business_id, viewed_on, visitor_key, source, created_at) values (?, ?, ?, ?, ?)',
            [$businessId, Jakarta::today(), self::key($visitor), $source, Jakarta::nowUtc()],
        ) > 0;
    }

    /** Catat tombol Bagikan yang berhasil dipakai (sekali per orang/hari/asal). */
    public static function recordShare(ConnectionInterface $db, string $slug, string $visitor, string $source): bool
    {
        $businessId = self::countableBusiness($db, $slug);
        if ($businessId === null || ! in_array($source, self::SHARE_SOURCES, true)) {
            return false;
        }

        return $db->affectingStatement(
            'insert ignore into share_events (business_id, shared_on, visitor_key, source, created_at) values (?, ?, ?, ?, ?)',
            [$businessId, Jakarta::today(), self::key($visitor), $source, Jakarta::nowUtc()],
        ) > 0;
    }

    /** Id bisnis publik untuk slug ini, atau null bila tidak dihitung. */
    private static function countableBusiness(ConnectionInterface $db, string $slug): ?string
    {
        if (in_array(AppDb::role(), ['seller', 'admin', 'coordinator'], true)) {
            return null;
        }

        return $db->selectOne('select id from businesses where slug = ? and is_hidden = 0', [$slug])?->id;
    }

    /** Kode pengunjung satu arah; tidak bisa dikembalikan ke id akun/sesi. */
    private static function key(string $visitor): string
    {
        return hash_hmac('sha256', $visitor, (string) config('app.key'));
    }
}
