<?php

namespace App\Http\Requests\Admin;

use Illuminate\Database\ConnectionInterface;

/**
 * Denah stan versi server, SAMA dengan resources/js/lib/layout.ts.
 *
 * Lapangan 30 × 30 m, 10 pulau, 38 tenda berhuruf A–Z lalu AA–AL. Satu tenda = 2 slot brand
 * (1 = sisi atas/bawah yang menghadap jalan, 2 = sisi kiri/kanan), jadi kode stan = huruf
 * tenda + slot, mis. "AF2". Tenda AE (Tel-U Fresh), AI (sponsor), dan AJ (endowment) dipakai penuh, bukan slot brand.
 * Kalau denah di layout.ts berubah, ubah juga daftar di bawah.
 *
 * Batch: 1 = jualan Senin–Selasa (hari acara ke-1 & 2), 2 = Rabu–Kamis (hari ke-3 & 4),
 * 3 = ikut kedua batch. Slot yang sama boleh dipakai brand lain di batch lain.
 */
final class StandLayout
{
    public const CODE_REGEX = '/^([A-Z]|A[A-L])([12])$/';

    public const BATCH_ONE = 1;

    public const BATCH_TWO = 2;

    public const BATCH_BOTH = 3;

    /** Pulau => huruf tenda, urut kiri bawah, kanan bawah, kiri atas, kanan atas (pulau 1 & 2 hanya 3 tenda). */
    public const ISLANDS = [
        '1' => ['A', 'B', 'C'],
        '2' => ['D', 'E', 'F'],
        '3' => ['G', 'H', 'I', 'J'],
        '4' => ['K', 'L', 'M', 'N'],
        '5' => ['O', 'P', 'Q', 'R'],
        '6' => ['S', 'T', 'U', 'V'],
        '7' => ['W', 'X', 'Y', 'Z'],
        '8' => ['AA', 'AB', 'AC', 'AD'],
        '9' => ['AE', 'AF', 'AG', 'AH'],
        '10' => ['AI', 'AJ', 'AK', 'AL'],
    ];

    /** Tenda penuh (bukan slot brand). */
    public const RESERVED = ['AE' => 'Tel-U Fresh', 'AI' => 'Sponsor', 'AJ' => 'Endowment'];

    /** Slot khusus panitia (hanya label di peta, tanpa akun/profil bisnis). Tidak bisa diberikan ke brand. */
    public const RESERVED_SLOTS = ['S2' => 'HIMA MBTI', 'AL2' => 'PANDI'];

    public const CODE_MESSAGE = 'Kode stan harus huruf tenda A–AL + slot 1/2, mis. AF2 (tenda AE, AI, dan AJ khusus Tel-U Fresh/sponsor/endowment; S2 khusus HIMA MBTI, AL2 khusus PANDI).';

    /** Rapikan masukan: spasi dibuang, huruf besar. */
    public static function normalize(?string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    /**
     * @return array{tent: string, slot: int, zone: string}|null
     */
    public static function parse(string $code): ?array
    {
        if (! preg_match(self::CODE_REGEX, $code, $m) || isset(self::RESERVED[$m[1]]) || isset(self::RESERVED_SLOTS[$code])) {
            return null;
        }
        foreach (self::ISLANDS as $zone => $tents) {
            if (in_array($m[1], $tents, true)) {
                return ['tent' => $m[1], 'slot' => (int) $m[2], 'zone' => (string) $zone];
            }
        }

        return null;
    }

    /** Batch yang berjualan pada hari acara ke-N (null = di luar acara → Batch 1 ditampilkan lebih dulu). */
    public static function batchForDay(?int $day): int
    {
        return $day !== null && $day >= 3 ? self::BATCH_TWO : self::BATCH_ONE;
    }

    /** Batch yang bentrok bila sebuah slot dipakai di batch $batch (batch 3 bentrok dengan semua). */
    public static function clashingBatches(int $batch): array
    {
        return $batch === self::BATCH_BOTH
            ? [self::BATCH_ONE, self::BATCH_TWO, self::BATCH_BOTH]
            : [$batch, self::BATCH_BOTH];
    }

    /**
     * Nama bisnis lain yang sudah memakai slot ini di batch yang bentrok (null = slot bebas).
     * Dipanggil di dalam transaksi; baris dikunci supaya dua admin tidak mengisi slot yang sama.
     */
    public static function takenBy(ConnectionInterface $db, string $code, int $batch, ?string $exceptId = null): ?string
    {
        $batches = self::clashingBatches($batch);
        $row = $db->selectOne(
            'select name from businesses where stand_code = ? and batch in ('.implode(',', array_fill(0, count($batches), '?')).')'
            .($exceptId ? ' and id <> ?' : '').' limit 1 for update',
            [$code, ...$batches, ...($exceptId ? [$exceptId] : [])],
        );

        return $row?->name;
    }
}
