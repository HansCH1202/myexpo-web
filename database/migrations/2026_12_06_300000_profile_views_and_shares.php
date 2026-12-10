<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Metrik dashboard penjual: kunjungan profil & tautan berbagi.
 *
 * profile_views: SATU baris per (bisnis, pengunjung, tanggal WIB). Pengunjung disimpan
 *   sebagai kode acak satu arah (HMAC dari id akun / sesi tamu), bukan identitas.
 *   Buka profil berkali-kali di hari yang sama = tetap 1 (INSERT IGNORE).
 *   `source` = asal kunjungan pertama hari itu (tautan Bagikan, Instagram, WhatsApp) atau NULL.
 * share_events: tombol Bagikan yang berhasil dipakai, satu per (bisnis, pengunjung, tanggal, asal).
 *
 * Aplikasi hanya boleh SELECT + INSERT (lihat myexpo:db-users, APPEND_ONLY).
 */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        $db->unprepared(<<<'SQL'
            CREATE TABLE profile_views (
              business_id CHAR(36) NOT NULL,
              viewed_on DATE NOT NULL,
              visitor_key CHAR(64) COLLATE ascii_bin NOT NULL,
              source VARCHAR(20) NULL,
              created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
              PRIMARY KEY (business_id, viewed_on, visitor_key),
              KEY profile_views_business_time_idx (business_id, created_at),
              CONSTRAINT profile_views_business_fk FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE CASCADE
            ) ENGINE=InnoDB
            SQL);
        $db->unprepared(<<<'SQL'
            CREATE TABLE share_events (
              business_id CHAR(36) NOT NULL,
              shared_on DATE NOT NULL,
              visitor_key CHAR(64) COLLATE ascii_bin NOT NULL,
              source VARCHAR(20) NOT NULL,
              created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
              PRIMARY KEY (business_id, shared_on, visitor_key, source),
              CONSTRAINT share_events_business_fk FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE CASCADE
            ) ENGINE=InnoDB
            SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);
        $db->unprepared('DROP TABLE IF EXISTS share_events');
        $db->unprepared('DROP TABLE IF EXISTS profile_views');
    }
};
