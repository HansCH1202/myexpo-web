<?php

namespace App\Support;

/**
 * Pengganti kebijakan RLS PostgreSQL: potongan SQL "baris mana yang boleh
 * DILIHAT pengguna ini", memakai variabel sesi dari AppDb::asUser().
 *
 * Pakai di setiap query baca yang bukan milik sendiri secara jelas, mis.:
 *
 *     $db->select('select p.id, p.name from products p
 *         where '.Visibility::products('p').' and p.business_id = ?', [$id]);
 *
 * Untuk MENGUBAH data, selalu sertakan syarat pemilik secara eksplisit
 * (mis. `where id = ? and business_id = @app_biz`) lalu periksa jumlah baris
 * yang berubah; 0 baris = tidak berhak/tidak ada -> 404.
 *
 * Alias tabel dikirim sebagai parameter dan HARUS berupa nama alias tetap di
 * kode (bukan input pengguna).
 */
final class Visibility
{
    /** Bisnis: yang tidak disembunyikan publik; pemilik & staf melihat semua. */
    public static function businesses(string $b = 'b'): string
    {
        return "({$b}.is_hidden = 0 or {$b}.id = @app_biz or @app_staff = 1)";
    }

    /** Token QR check-in: hanya pemilik bisnis dan staf. */
    public static function checkinTokens(string $t = 't'): string
    {
        return "({$t}.business_id = @app_biz or @app_staff = 1)";
    }

    /** Profil: diri sendiri; staf melihat semua. */
    public static function profiles(string $p = 'pr'): string
    {
        return "({$p}.id = @app_uid or @app_staff = 1)";
    }

    /** Produk: milik bisnis yang tampil; pemilik & staf melihat semua. */
    public static function products(string $p = 'p'): string
    {
        return "({$p}.business_id = @app_biz or @app_staff = 1 or exists (
            select 1 from businesses vb where vb.id = {$p}.business_id and vb.is_hidden = 0))";
    }

    /** Postingan: yang tidak disembunyikan dari bisnis yang tampil; pemilik & staf melihat semua. */
    public static function posts(string $p = 'po'): string
    {
        return "({$p}.deleted_at is null and ({$p}.business_id = @app_biz or @app_staff = 1 or ({$p}.hidden_at is null and exists (
            select 1 from businesses vb where vb.id = {$p}.business_id and vb.is_hidden = 0))))";
    }

    /** Voucher: yang aktif (dan bisnisnya tampil, untuk Voucher Drop); pemilik & staf melihat semua. */
    public static function vouchers(string $v = 'v'): string
    {
        return "({$v}.business_id = @app_biz or @app_staff = 1 or ({$v}.is_active = 1 and (
            {$v}.kind = 'badge' or exists (
                select 1 from businesses vb where vb.id = {$v}.business_id and vb.is_hidden = 0))))";
    }

    /** Klaim voucher: milik sendiri, yang ditebus di bisnis sendiri, atau staf. */
    public static function voucherClaims(string $c = 'c'): string
    {
        return "({$c}.user_id = @app_uid or {$c}.redeemed_business_id = @app_biz or @app_staff = 1)";
    }

    /** Penjualan (dan item/riwayatnya lewat join ke sales): bisnis sendiri atau staf. */
    public static function sales(string $s = 's'): string
    {
        return "({$s}.business_id = @app_biz or @app_staff = 1)";
    }

    /** Check-in, upvote, wishlist, suara polling: milik sendiri (staf boleh melihat check-in). */
    public static function ownRows(string $alias, bool $staffToo = false): string
    {
        return $staffToo
            ? "({$alias}.user_id = @app_uid or @app_staff = 1)"
            : "({$alias}.user_id = @app_uid)";
    }

    /** Log admin: hanya staf. */
    public static function staffOnly(): string
    {
        return '(@app_staff = 1)';
    }
}
