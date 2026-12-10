<?php

namespace App\Services\Rules;

use App\Exceptions\BusinessRuleException;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * Aturan voucher (dulu fungsi claim_voucher dan trigger guard_voucher_update).
 * Semua method WAJIB dipanggil di dalam AppDb::asUser().
 */
final class Vouchers
{
    /** Huruf/angka tanpa yang mudah tertukar (O/0, I/1). */
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function generateCode(int $length = 6): string
    {
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }

    /**
     * Klaim Voucher Drop. Baris voucher dikunci (FOR UPDATE) sehingga ratusan
     * klaim serentak diproses bergiliran dan kuota tidak mungkin terlampaui.
     * Klaim ulang mengembalikan kode yang sama.
     */
    public static function claim(ConnectionInterface $db, string $voucherId): string
    {
        $uid = AppDb::userId();
        if ($uid === null) {
            throw new BusinessRuleException('Masuk dulu untuk mengklaim voucher.');
        }
        AppDb::visitorOnly();

        $v = $db->selectOne(
            'select v.id, v.kind, v.business_id, v.is_active, v.quota, v.claimed_count,
                v.claim_starts_at, v.claim_ends_at, b.is_hidden as business_hidden
             from vouchers v left join businesses b on b.id = v.business_id
             where v.id = ? for update',
            [$voucherId],
        );
        if ($v === null || ! $v->is_active) {
            throw new BusinessRuleException('Voucher tidak tersedia.');
        }
        if ($v->kind !== 'business') {
            throw new BusinessRuleException('Voucher panitia ditukar lewat menu badge.');
        }
        if ($v->business_hidden) {
            throw new BusinessRuleException('Voucher tidak tersedia.');
        }
        if (AppDb::businessId() !== null && AppDb::businessId() === $v->business_id) {
            throw new BusinessRuleException('Tidak bisa mengklaim voucher bisnis sendiri.');
        }
        $now = Jakarta::nowUtc();
        if ($now < $v->claim_starts_at) {
            throw new BusinessRuleException('Klaim voucher belum dibuka.');
        }
        if ($now > $v->claim_ends_at) {
            throw new BusinessRuleException('Masa klaim voucher sudah berakhir.');
        }

        $existing = $db->selectOne(
            'select code from voucher_claims where voucher_id = ? and user_id = ? for update',
            [$v->id, $uid],
        );
        if ($existing !== null) {
            return $existing->code;
        }
        if ((int) $v->claimed_count >= (int) $v->quota) {
            throw new BusinessRuleException('Kuota voucher sudah habis.');
        }

        for ($attempt = 0; ; $attempt++) {
            $code = 'MX-'.self::generateCode();
            try {
                $db->insert(
                    'insert into voucher_claims (id, voucher_id, user_id, code) values (?, ?, ?, ?)',
                    [(string) Str::uuid(), $v->id, $uid, $code],
                );
                break;
            } catch (QueryException $e) {
                // Tabrakan kode acak (sangat jarang): coba kode lain.
                if (($e->errorInfo[1] ?? null) !== 1062 || $attempt >= 5) {
                    throw $e;
                }
            }
        }
        $db->update('update vouchers set claimed_count = claimed_count + 1 where id = ?', [$v->id]);

        return $code;
    }

    /**
     * Akhir hari jualan terakhir stan (UTC, format database): Batch 1 = hari ke-2, Batch 2 dan
     * Batch 3 = hari terakhir acara, pada jam tutup acara (13.30 WIB).
     */
    public static function sellingEnd(ConnectionInterface $db, string $biz): string
    {
        $row = $db->selectOne(
            "select b.batch, e.starts_on, e.ends_on, time_format(e.closes_at, '%H:%i:%s') as closes_at
             from businesses b join events e on e.id = 1 where b.id = ?",
            [$biz],
        );
        $lastDay = (int) $row->batch === 1
            ? CarbonImmutable::parse($row->starts_on)->addDay()->toDateString()
            : $row->ends_on;

        return Jakarta::toDb("{$lastDay} {$row->closes_at}");
    }

    /**
     * Voucher Drop tidak boleh bisa diklaim atau ditebus setelah hari jualan terakhir stan
     * (setelah itu stannya sudah tidak ada). Nilai lama yang tidak diubah tetap boleh disimpan.
     *
     * @param  array{claim_ends_at: string, redeem_until: string}  $new  waktu UTC
     */
    public static function guardSellingDays(ConnectionInterface $db, string $biz, array $new, ?object $old = null): void
    {
        $end = self::sellingEnd($db, $biz);
        foreach (['claim_ends_at', 'redeem_until'] as $column) {
            $unchanged = $old !== null && self::timestamp($new[$column]) === self::timestamp($old->{$column});
            if (! $unchanged && self::timestamp($new[$column]) > self::timestamp($end)) {
                $label = CarbonImmutable::parse($end, 'UTC')->setTimezone(Jakarta::TZ)->locale('id')->translatedFormat('j F, H.i');
                throw new BusinessRuleException("Klaim dan penebusan voucher paling lambat {$label} WIB, hari jualan terakhir stanmu.");
            }
        }
    }

    /**
     * Setelah ada yang klaim, isi manfaat voucher tidak boleh diubah (adil bagi
     * pengunjung). Yang masih boleh: aktif/nonaktif, tambah kuota, syarat teks,
     * perpanjang masa tebus.
     *
     * @param  object  $old  baris voucher saat ini (diambil dengan FOR UPDATE)
     * @param  array<string, mixed>  $new  kolom yang akan disimpan (waktu dalam UTC)
     */
    public static function guardUpdate(object $old, array $new): void
    {
        if ((int) $old->claimed_count === 0) {
            return;
        }
        foreach (['title', 'discount_type', 'discount_value', 'min_purchase', 'max_discount', 'claim_starts_at'] as $column) {
            if (array_key_exists($column, $new) && ! self::same($old->{$column}, $new[$column])) {
                throw new BusinessRuleException('Voucher sudah diklaim pengunjung, manfaat dan jadwalnya tidak bisa diubah.');
            }
        }
        if (array_key_exists('redeem_until', $new) && self::timestamp($new['redeem_until']) < self::timestamp($old->redeem_until)) {
            throw new BusinessRuleException('Voucher sudah diklaim pengunjung, manfaat dan jadwalnya tidak bisa diubah.');
        }
        if (array_key_exists('quota', $new) && (int) $new['quota'] < (int) $old->claimed_count) {
            throw new BusinessRuleException('Kuota tidak boleh lebih kecil dari jumlah yang sudah diklaim.');
        }
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return (int) $a === (int) $b;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]/', (string) $a)) {
            return self::timestamp($a) === self::timestamp($b);
        }

        return (string) $a === (string) $b;
    }

    private static function timestamp(mixed $value): string
    {
        return substr(Jakarta::toDb((string) $value, 'UTC'), 0, 19);
    }
}
