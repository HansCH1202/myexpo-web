<?php

namespace App\Services\Rules;

use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Pembuatan bisnis (dulu trigger create_checkin_token) dan perubahan status stan
 * (dulu trigger touch_business). Pemanggil WAJIB sudah mengecek hak (admin).
 */
final class Businesses
{
    /**
     * Sisipkan bisnis baru + token QR check-in-nya.
     *
     * @param  array<string, mixed>  $columns  kolom bisnis (tanpa id)
     * @return string id bisnis
     */
    public static function insert(ConnectionInterface $db, array $columns): string
    {
        $id = (string) Str::uuid();
        $columns = ['id' => $id] + $columns;
        $db->insert(
            'insert into businesses ('.implode(', ', array_keys($columns)).') values ('
                .implode(', ', array_fill(0, count($columns), '?')).')',
            array_values($columns),
        );
        $db->insert(
            'insert into business_checkin_tokens (business_id, token) values (?, ?)',
            [$id, self::newToken()],
        );

        return $id;
    }

    public static function newToken(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Status stan yang berlaku hari ini (SQL, alias tabel businesses = $b). Status kembali
     * "Buka" setiap pagi: pilihan penjual (Habis/Terbatas) hanya berlaku di hari ia memilihnya
     * (@app_today_start = 00.00 WIB hari ini, dalam UTC).
     */
    public const STATUS_TODAY_SQL = "case when b.stand_status_updated_at is null or b.stand_status_updated_at < @app_today_start
            then 'open' else b.stand_status end";

    public static function standStatusTodaySql(string $b = 'b'): string
    {
        return str_replace('b.', "{$b}.", self::STATUS_TODAY_SQL);
    }

    /**
     * Ubah status stan (open/low/out). stand_status_updated_at berubah bila statusnya berubah,
     * atau bila pilihan terakhir dibuat sebelum hari ini (supaya memilih "Habis" lagi di hari
     * berikutnya tetap berlaku, lihat standStatusTodaySql). Pemanggil WAJIB sudah memastikan $businessId
     * milik pengguna (penjual: AppDb::businessId()) atau pengguna admin.
     */
    public static function setStandStatus(ConnectionInterface $db, string $businessId, string $status): void
    {
        $now = Jakarta::nowUtc();
        $db->update(
            'update businesses set stand_status_updated_at = ?, stand_status = ?, updated_at = ?
             where id = ? and (stand_status <> ? or stand_status_updated_at is null or stand_status_updated_at < @app_today_start)',
            [$now, $status, $now, $businessId, $status],
        );
    }
}
