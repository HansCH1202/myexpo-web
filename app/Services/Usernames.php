<?php

namespace App\Services;

use App\Support\AppDb;
use Normalizer;

/**
 * Aturan username. SATU fungsi normalisasi dipakai saat menyimpan (buat akun, impor CSV)
 * DAN saat login, supaya "  nourish  &  nosh " masuk ke akun "Nourish & Nosh".
 *
 * - Akun brand (penjual): nama brand asli, 2–40 karakter, huruf/angka/spasi/& . ' ! - ( ) _,
 *   diawali huruf atau angka.
 * - Akun lain (pengunjung, staf): aturan lama, 3–20 huruf kecil/angka/garis bawah.
 * - Kunci login (key) = huruf kecil; kerangka (skeleton) = hanya a-z0-9, untuk menolak nama mirip.
 */
final class Usernames
{
    public const BRAND_REGEX = "/^[A-Za-z0-9][A-Za-z0-9 &.'!()_-]{1,39}$/";

    public const VISITOR_REGEX = '/^[a-z0-9_]{3,20}$/';

    public const BRAND_MESSAGE = "Username 2–40 karakter, diawali huruf/angka; boleh huruf, angka, spasi, dan & . ' ! - ( ) _";

    public const VISITOR_MESSAGE = 'Username 3–20 karakter: huruf kecil, angka, atau garis bawah.';

    public const TAKEN_MESSAGE = 'Username sudah dipakai.';

    public const SIMILAR_MESSAGE = 'Username terlalu mirip dengan akun lain.';

    /** Panjang maksimum masukan mentah sebelum dirapikan (mencegah teks raksasa). */
    public const MAX_INPUT = 120;

    /** Rapikan: NFKC, spasi tak terlihat, karakter tak terlihat, kutip, trim, spasi ganda. */
    public static function normalize(?string $value): string
    {
        $s = (string) $value;
        if ($s === '' || ! mb_check_encoding($s, 'UTF-8')) {
            return '';
        }
        $s = Normalizer::normalize($s, Normalizer::FORM_KC) ?: $s;
        $s = preg_replace('/[\x{00A0}\x{2000}-\x{200A}\x{202F}\x{3000}]/u', ' ', $s);
        $s = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $s);
        $s = preg_replace('/[\x{2019}\x{2018}`\x{00B4}]/u', "'", $s);
        $s = trim($s, " \t\n\r\0\x0B");

        return preg_replace('/\s+/u', ' ', $s);
    }

    /** Kunci login & keunikan: huruf kecil dari hasil normalisasi. */
    public static function key(string $normalized): string
    {
        return mb_strtolower($normalized);
    }

    /** Kerangka anti nama mirip: "Pick Me Up!" -> "pickmeup". Null bila kosong. */
    public static function skeleton(string $normalized): ?string
    {
        $s = preg_replace('/[^a-z0-9]/', '', strtolower($normalized));

        return $s === '' ? null : $s;
    }

    public static function validBrand(string $normalized): bool
    {
        return preg_match(self::BRAND_REGEX, $normalized) === 1;
    }

    public static function validVisitor(string $normalized): bool
    {
        return preg_match(self::VISITOR_REGEX, $normalized) === 1;
    }

    /** Pesan galat bila username sudah dipakai / mirip akun lain; null bila masih bebas. */
    public static function conflict(string $normalized, ?string $ignoreUserId = null): ?string
    {
        // Tabel akun (bukan data acara); sama seperti Accounts::create, dibaca langsung.
        $db = AppDb::connection();
        $ignore = $ignoreUserId ?? '';
        if ($db->selectOne('select 1 as x from users where username_key = ? and id <> ?', [self::key($normalized), $ignore])) {
            return self::TAKEN_MESSAGE;
        }
        $skeleton = self::skeleton($normalized);
        if ($skeleton !== null && $db->selectOne('select 1 as x from users where username_skeleton = ? and id <> ?', [$skeleton, $ignore])) {
            return self::SIMILAR_MESSAGE;
        }

        return null;
    }

    /**
     * Aturan validasi Laravel untuk masukan yang SUDAH dirapikan (prepareForValidation).
     *
     * @return array<int, mixed>
     */
    public static function rules(bool $brand): array
    {
        return [
            'required',
            'string',
            function (string $attribute, mixed $value, \Closure $fail) use ($brand): void {
                if (! is_string($value) || ! ($brand ? self::validBrand($value) : self::validVisitor($value))) {
                    $fail($brand ? self::BRAND_MESSAGE : self::VISITOR_MESSAGE);

                    return;
                }
                if (($message = self::conflict($value)) !== null) {
                    $fail($message);
                }
            },
        ];
    }
}
