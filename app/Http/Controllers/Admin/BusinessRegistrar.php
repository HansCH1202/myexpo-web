<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\StandLayout;
use App\Models\User;
use App\Services\Accounts;
use App\Services\Rules\Businesses;
use App\Services\Usernames;
use App\Support\AppDb;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mendaftarkan bisnis + akun penjual bersama (dipakai form "Daftarkan").
 *
 * Pemanggil WAJIB sudah memastikan $admin berperan admin (middleware role:admin
 * + AdminRequest/AdminAccess). Bisnis dan akun dibuat dalam satu transaksi:
 * kalau akun gagal dibuat, bisnisnya juga batal.
 */
final class BusinessRegistrar
{
    /**
     * Kategori, dibaca sebagai admin itu sendiri (tabel kategori publik).
     *
     * @return array<int, array{id: int, slug: string, name: string}>
     */
    public static function categories(User $admin): array
    {
        $rows = AppDb::asUser($admin, fn ($db) => $db->select(
            'select id, slug, name from categories order by sort_order, id',
        ));

        $categories = [];
        foreach ($rows as $row) {
            $categories[(int) $row->id] = ['id' => (int) $row->id, 'slug' => $row->slug, 'name' => $row->name];
        }

        return $categories;
    }

    /**
     * Kode stan harus ada di denah dan kategori harus dikenal. Denah 38 tenda tidak lagi
     * membatasi kategori per tenda (penempatan diatur panitia).
     *
     * @param  array<int, array{id: int, slug: string, name: string}>  $categories
     */
    public static function categoryError(string $standCode, int $categoryId, array $categories): ?string
    {
        if (StandLayout::parse($standCode) === null) {
            return StandLayout::CODE_MESSAGE;
        }
        if (! isset($categories[$categoryId])) {
            return 'Kategori tidak dikenal.';
        }

        return null;
    }

    /**
     * Password ditentukan admin dan WAJIB diganti penjual saat pertama masuk, supaya
     * admin tidak lagi tahu password akun penjual.
     *
     * @param  array{name: string, program_study: ?string, category_id: int, stand_code: string, batch?: int, username: string, password: string}  $data
     * @return array{businessId: string, slug: string, name: string, standCode: string, username: string, password: string}
     *
     * @throws ValidationException
     */
    public static function register(User $admin, array $data): array
    {
        $password = $data['password'];

        try {
            return AppDb::connection()->transaction(function () use ($admin, $data, $password) {
                $spot = StandLayout::parse($data['stand_code']);
                $batch = (int) ($data['batch'] ?? StandLayout::BATCH_ONE);

                // asService: hanya admin yang boleh menambah bisnis. Peran admin sudah
                // dipastikan pemanggil. Businesses::insert juga membuat token QR check-in.
                $business = AppDb::asService(function (ConnectionInterface $db) use ($data, $spot, $batch) {
                    if (($other = StandLayout::takenBy($db, $data['stand_code'], $batch)) !== null) {
                        throw ValidationException::withMessages(['stand_code' => "Stan {$data['stand_code']} sudah dipakai {$other} di batch yang sama."]);
                    }
                    $slug = self::uniqueSlug($db, $data['name']);

                    $id = Businesses::insert($db, [
                        'slug' => $slug,
                        'name' => $data['name'],
                        'program_study' => $data['program_study'],
                        'category_id' => (int) $data['category_id'],
                        'stand_code' => $data['stand_code'],
                        'batch' => $batch,
                        'zone' => $spot['zone'] ?? null,
                    ]);

                    return (object) ['id' => $id, 'slug' => $slug];
                });

                Accounts::create(
                    $data['username'],
                    $password,
                    'seller',
                    $business->id,
                    displayName: $data['name'],
                    mustChangePassword: true,
                );

                Audit::record($admin, 'Daftarkan bisnis', 'business', $business->id, [
                    'name' => $data['name'],
                    'stand_code' => $data['stand_code'],
                    'username' => $data['username'],
                ]);

                return [
                    'businessId' => $business->id,
                    'slug' => $business->slug,
                    'name' => $data['name'],
                    'standCode' => $data['stand_code'],
                    'username' => $data['username'],
                    'password' => $password,
                ];
            });
        } catch (QueryException $e) {
            throw self::uniqueViolation($e) ?? $e;
        }
    }

    /** Slug dari nama; bila sudah dipakai, diberi akhiran -2, -3, dst. */
    public static function uniqueSlug(ConnectionInterface $db, string $name, array $reserved = []): string
    {
        $base = Str::of(str_replace('&', 'dan', Str::ascii(mb_strtolower($name))))
            ->replaceMatches('/[^a-z0-9]+/', '-')->trim('-')->limit(60, '')->trim('-')->toString();
        $base = $base !== '' ? $base : 'bisnis';

        for ($i = 1; ; $i++) {
            $slug = $i === 1 ? $base : "{$base}-{$i}";
            if (! in_array($slug, $reserved, true)
                && ! $db->selectOne('select 1 from businesses where slug = ?', [$slug])) {
                return $slug;
            }
        }
    }

    /** Dua admin menyimpan bersamaan: ubah galat UNIQUE database jadi pesan form. */
    public static function uniqueViolation(QueryException $e): ?ValidationException
    {
        // 1062 = ER_DUP_ENTRY (MySQL/MariaDB); pesannya memuat nama indeks UNIQUE.
        if (($e->errorInfo[1] ?? null) !== 1062) {
            return null;
        }
        $message = $e->getMessage();
        if (str_contains($message, 'stand_code') || str_contains($message, 'stand_batch')) {
            return ValidationException::withMessages(['stand_code' => 'Kode stan sudah dipakai.']);
        }
        if (str_contains($message, 'username_skeleton')) {
            return ValidationException::withMessages(['username' => Usernames::SIMILAR_MESSAGE]);
        }
        if (str_contains($message, 'username')) {
            return ValidationException::withMessages(['username' => Usernames::TAKEN_MESSAGE]);
        }

        return ValidationException::withMessages(['name' => 'Data ini sudah terdaftar.']);
    }
}
