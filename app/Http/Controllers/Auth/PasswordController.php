<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Ganti password sendiri (juga dipakai setelah panitia mereset password). */
class PasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Auth/GantiPassword', [
            'forced' => (bool) $request->user()->must_change_password,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', 'max:200', 'confirmed', Password::min(8), 'different:current_password'],
        ], [
            'current_password.current_password' => 'Password lama salah.',
            'password.different' => 'Password baru harus berbeda dari yang lama.',
        ]);

        $user->forceFill(['password' => $data['password'], 'must_change_password' => false])->save();

        // Keluarkan sesi lain milik akun ini (mis. HP anggota kelompok lain).
        DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $request->session()->getId())
            ->delete();
        $request->session()->regenerate();

        return redirect('/')->with('success', 'Password diganti.');
    }
}
