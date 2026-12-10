<?php

namespace App\Services;

use App\Models\Profile;
use App\Models\User;
use App\Support\AppDb;
use InvalidArgumentException;

/**
 * Satu-satunya tempat membuat akun. Akun (users) dan profilnya (profiles: peran,
 * bisnis) dibuat dalam satu transaksi: kalau salah satu gagal, keduanya batal.
 *
 * Pemanggil WAJIB sudah memastikan haknya:
 *  - daftar sendiri  -> selalu 'visitor' (RegisterController);
 *
 * Username: lihat Usernames (normalisasi, format brand vs pengunjung, kunci & kerangka unik).
 * Duplikat/mirip ditolak indeks UNIQUE users.username_key & users.username_skeleton (galat 1062).
 *  - akun penjual    -> hanya admin (controller admin, setelah authorize).
 */
final class Accounts
{
    public static function create(
        string $username,
        string $password,
        string $role = 'visitor',
        ?string $businessId = null,
        ?string $displayName = null,
        bool $mustChangePassword = false,
    ): User {
        if (! in_array($role, Profile::ROLES, true)) {
            throw new InvalidArgumentException("Peran tidak dikenal: {$role}");
        }
        if (($role === 'seller') !== ($businessId !== null)) {
            throw new InvalidArgumentException('Akun penjual wajib terhubung ke satu bisnis, peran lain tidak.');
        }
        // Akun brand: nama brand asli (Usernames::BRAND_REGEX). Akun lain: aturan lama, huruf kecil.
        $username = Usernames::normalize($username);
        if ($role === 'seller' ? ! Usernames::validBrand($username) : ! Usernames::validVisitor($username = strtolower($username))) {
            throw new InvalidArgumentException($role === 'seller' ? Usernames::BRAND_MESSAGE : Usernames::VISITOR_MESSAGE);
        }
        $skeleton = Usernames::skeleton($username);

        return AppDb::connection()->transaction(function ($db) use ($username, $skeleton, $password, $role, $businessId, $displayName, $mustChangePassword) {
            $user = new User;
            $user->forceFill([
                'username' => $username,
                'username_skeleton' => $skeleton,
                'password' => $password,
                'must_change_password' => $mustChangePassword,
                'raw_app_meta_data' => array_filter([
                    'role' => $role,
                    'business_id' => $businessId,
                    'display_name' => $displayName,
                ], fn ($v) => $v !== null),
            ])->save();

            $db->insert(
                'insert into profiles (id, username, display_name, role, business_id, wishlist_token) values (?, ?, ?, ?, ?, ?)',
                [$user->getKey(), $username, $displayName, $role, $businessId, bin2hex(random_bytes(9))],
            );

            return $user;
        });
    }
}
