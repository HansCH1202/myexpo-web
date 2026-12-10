<?php

namespace App\Support;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * SATU-SATUNYA pintu untuk membaca/menulis data acara (MySQL).
 *
 * MySQL tidak punya Row Level Security. Penggantinya ada tiga lapis:
 *  1. Setiap query menyaring sendiri baris yang boleh dilihat/diubah, memakai
 *     konteks pengguna yang dipasang kelas ini (lihat di bawah) dan potongan
 *     SQL di App\Support\Visibility (salinan kebijakan RLS lama).
 *  2. Akun database aplikasi berhak minimal (myexpo:db-users): tidak bisa
 *     mengubah struktur tabel, dan log (audit_log, sale_events) hanya bisa
 *     ditambah, tidak bisa diubah/dihapus.
 *  3. Tes per peran: yang tidak berhak harus DITOLAK (tests/Feature/**).
 *
 *  - asUser($user, fn)  untuk hampir semua hal. Di dalam callback, variabel
 *                       sesi MySQL berikut terisi dan boleh dipakai di SQL:
 *
 *                         @app_uid          id pengguna (NULL bila tamu)
 *
 *                         @app_biz          id bisnis milik pengguna (NULL bila bukan penjual)
 *
 *                         @app_role         peran pengguna (NULL bila tamu)
 *
 *                         @app_staff        1 bila admin/koordinator, selain itu 0
 *
 *                         @app_admin        1 bila admin, selain itu 0
 *
 *                         @app_today        tanggal hari ini WIB ('Y-m-d')
 *
 *                         @app_today_start  00.00 WIB hari ini dalam UTC
 *                       Nilai NULL membuat perbandingan bernilai salah, jadi
 *                       lupa login = tidak melihat apa-apa, bukan melihat semua.
 *  - asService(fn)      tanpa identitas pengguna (@app_uid dll. NULL). HANYA untuk
 *                       kode admin/sistem yang SUDAH mengecek peran, atau untuk
 *                       data publik agregat. Setiap pemakaian wajib diberi
 *                       komentar alasannya.
 *
 * Semua dijalankan dalam satu transaksi. BusinessRuleException dari kode aturan
 * (App\Services\Rules\*) membatalkan transaksi dan ditampilkan sebagai toast.
 */
final class AppDb
{
    public const CONNECTION = 'mysql';

    /** @var list<array{uid: ?string, biz: ?string, role: ?string}> */
    private static array $stack = [];

    /**
     * @template T
     *
     * @param  Closure(ConnectionInterface): T  $callback
     * @return T
     */
    public static function asUser(?User $user, Closure $callback): mixed
    {
        $profile = $user?->profile();

        return self::run([
            'uid' => $user?->getKey(),
            'biz' => $profile?->businessId,
            'role' => $profile?->role,
        ], $callback);
    }

    /**
     * @template T
     *
     * @param  Closure(ConnectionInterface): T  $callback
     * @return T
     */
    public static function asService(Closure $callback): mixed
    {
        return self::run(['uid' => null, 'biz' => null, 'role' => null], $callback);
    }

    /**
     * Admin/koordinator MELIHAT angka satu bisnis seperti dashboard penjualnya: @app_biz diisi
     * bisnis target, peran tetap peran staf. Transaksinya READ ONLY, jadi query tulis apa pun
     * di dalam blok ini ditolak MySQL. Hanya untuk halaman lihat yang sudah mengecek peran.
     *
     * @template T
     *
     * @param  Closure(ConnectionInterface): T  $callback
     * @return T
     */
    public static function asStaffViewingBusiness(User $staff, string $businessId, Closure $callback): mixed
    {
        $role = $staff->profile()?->role;
        if (! in_array($role, ['admin', 'coordinator'], true)) {
            throw new LogicException('Hanya admin/koordinator yang boleh melihat bisnis lain.');
        }

        return self::run(['uid' => $staff->getKey(), 'biz' => $businessId, 'role' => $role], $callback, readOnly: true);
    }

    public static function connection(): ConnectionInterface
    {
        return DB::connection(self::CONNECTION);
    }

    /** Id pengguna di blok asUser yang sedang berjalan (null bila tamu/asService). */
    public static function userId(): ?string
    {
        return self::current()['uid'];
    }

    /** Id bisnis milik pengguna di blok asUser yang sedang berjalan. */
    public static function businessId(): ?string
    {
        return self::current()['biz'];
    }

    public static function role(): ?string
    {
        return self::current()['role'];
    }

    /**
     * Fitur pengunjung (upvote, wishlist, klaim voucher, check-in, polling) hanya untuk akun
     * pengunjung. Penjual: lapis kedua setelah middleware KeepSellersOut. Admin dan koordinator
     * boleh melihat halaman pengunjung, tapi tidak ikut menambah angka acara.
     */
    public static function visitorOnly(): void
    {
        $role = self::current()['role'];
        if ($role === 'seller') {
            throw new BusinessRuleException('Akun penjual tidak bisa memakai fitur pengunjung.');
        }
        if ($role !== null && $role !== 'visitor') {
            throw new BusinessRuleException('Akun panitia tidak bisa memakai fitur pengunjung.');
        }
    }

    public static function isAdmin(): bool
    {
        return self::current()['role'] === 'admin';
    }

    public static function isStaff(): bool
    {
        return in_array(self::current()['role'], ['admin', 'coordinator'], true);
    }

    /**
     * @return array{uid: ?string, biz: ?string, role: ?string}
     */
    private static function current(): array
    {
        if (self::$stack === []) {
            throw new LogicException('Hanya boleh dipanggil di dalam AppDb::asUser()/asService().');
        }

        return self::$stack[array_key_last(self::$stack)];
    }

    /**
     * @template T
     *
     * @param  array{uid: ?string, biz: ?string, role: ?string}  $context
     * @param  Closure(ConnectionInterface): T  $callback
     * @return T
     */
    private static function run(array $context, Closure $callback, bool $readOnly = false): mixed
    {
        $db = self::connection();
        self::$stack[] = $context;
        self::apply($db, $context);

        try {
            // Berlaku untuk transaksi berikutnya saja. Di dalam transaksi yang sudah terbuka sifatnya
            // tidak bisa diubah lagi, jadi blok bersarang DITOLAK supaya perlindungan tidak hilang
            // diam-diam. Pengecualian: tes (setiap tes dibungkus transaksi DatabaseTransactions).
            if ($readOnly) {
                if ($db->transactionLevel() === 0) {
                    $db->statement('set transaction read only');
                } elseif (! app()->runningUnitTests()) {
                    throw new LogicException('Blok baca-saja tidak boleh dijalankan di dalam transaksi lain.');
                }
            }

            return $db->transaction(fn (ConnectionInterface $db) => $callback($db));
        } catch (QueryException $e) {
            throw BusinessRuleException::fromQueryException($e) ?? $e;
        } finally {
            array_pop(self::$stack);
            // Kembalikan konteks blok luar (bila bersarang), atau kosongkan
            // supaya tidak terbawa ke query berikutnya di koneksi yang sama.
            self::apply($db, self::$stack === [] ? null : self::$stack[array_key_last(self::$stack)]);
        }
    }

    /**
     * @param  array{uid: ?string, biz: ?string, role: ?string}|null  $context
     */
    private static function apply(ConnectionInterface $db, ?array $context): void
    {
        $role = $context['role'] ?? null;
        $db->statement(
            'set @app_uid = ?, @app_biz = ?, @app_role = ?, @app_staff = ?, @app_admin = ?, @app_today = ?, @app_today_start = ?',
            [
                $context['uid'] ?? null,
                $context['biz'] ?? null,
                $role,
                $context === null ? null : (int) in_array($role, ['admin', 'coordinator'], true),
                $context === null ? null : (int) ($role === 'admin'),
                $context === null ? null : Jakarta::today(),
                $context === null ? null : Jakarta::todayStartUtc(),
            ],
        );
    }
}
