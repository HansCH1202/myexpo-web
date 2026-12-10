<?php

namespace App\Http\Controllers\Admin;

/**
 * Password sementara untuk akun baru / reset. Ditampilkan SEKALI ke admin lewat
 * respons JSON (tidak lewat sesi/flash, tidak dicatat di log atau audit), lalu
 * pemilik akun wajib menggantinya saat masuk (must_change_password).
 */
final class TemporaryPassword
{
    /** Tanpa huruf/angka yang mirip (0/o, 1/l/i) supaya mudah dibacakan. */
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public static function generate(int $length = 10): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= self::ALPHABET[random_int(0, $max)];
        }

        return $password;
    }
}
