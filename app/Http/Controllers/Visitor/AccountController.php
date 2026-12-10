<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Visitor\UpdateAccountRequest;
use App\Models\User;
use App\Support\AppDb;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * CONTOH POLA untuk semua fitur:
 *  1. route di grup yang benar (auth / role)        -> routes/visitor.php
 *  2. validasi input di Form Request                 -> UpdateAccountRequest
 *  3. baca/tulis HANYA lewat AppDb::asUser()         -> syarat pemilik di WHERE
 *  4. kirim ke browser hanya kolom yang dibutuhkan   -> props Inertia
 *  5. tes: berhasil + DITOLAK untuk yang tak berhak  -> tests/Feature/Visitor/AccountTest.php
 */
class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('Pengunjung/Akun', [
            // Halaman akun hanya berisi nama tampilan & keamanan (voucher/stamp ada di Aktivitas & Beranda).
            'profile' => $user->profile()->toClient(),
        ]);
    }

    public function update(UpdateAccountRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $name = trim((string) $request->validated('display_name')) ?: null;

        // Hanya kolom display_name yang ditulis, dan hanya baris milik sendiri
        // (@app_uid). Kolom lain (mis. role) tidak pernah diambil dari input.
        AppDb::asUser($user, fn ($db) => $db->update(
            'update profiles set display_name = ? where id = @app_uid',
            [$name],
        ));
        $user->forgetProfile();

        return back()->with('success', 'Nama tampilan disimpan.');
    }
}
