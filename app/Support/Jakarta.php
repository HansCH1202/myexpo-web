<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Waktu acara. Database menyimpan semua waktu dalam UTC; batas "hari ini"
 * selalu mengikuti WIB (Asia/Jakarta, tanpa jam musim panas).
 */
final class Jakarta
{
    public const TZ = 'Asia/Jakarta';

    /** Tanggal hari ini di WIB, format Y-m-d. */
    public static function today(): string
    {
        return CarbonImmutable::now(self::TZ)->toDateString();
    }

    /** Pukul 00.00 WIB hari ini, dalam UTC (untuk dibandingkan dengan kolom DATETIME). */
    public static function todayStartUtc(): string
    {
        return CarbonImmutable::now(self::TZ)->startOfDay()->utc()->format('Y-m-d H:i:s.u');
    }

    /** Pukul 00.00 WIB pada tanggal tertentu (Y-m-d), dalam UTC. */
    public static function dayStartUtc(string $date): string
    {
        return CarbonImmutable::parse($date, self::TZ)->startOfDay()->utc()->format('Y-m-d H:i:s.u');
    }

    /** Sekarang dalam UTC, format kolom DATETIME(6). */
    public static function nowUtc(): string
    {
        return CarbonImmutable::now('UTC')->format('Y-m-d H:i:s.u');
    }

    /** Ubah waktu apa pun (string ber-zona, atau objek) menjadi string DATETIME UTC untuk disimpan. */
    public static function toDb(string|DateTimeInterface $value, string $assumeTz = self::TZ): string
    {
        $time = $value instanceof DateTimeInterface
            ? CarbonImmutable::instance($value)
            : CarbonImmutable::parse($value, $assumeTz);

        return $time->utc()->format('Y-m-d H:i:s.u');
    }

    /** Nilai kolom DATETIME (UTC) menjadi ISO 8601 ber-zona untuk browser, mis. 2026-12-14T02:00:00Z. */
    public static function iso(?string $utc): ?string
    {
        return $utc === null || $utc === '' ? null : CarbonImmutable::parse($utc, 'UTC')->utc()->toIso8601ZuluString();
    }
}
