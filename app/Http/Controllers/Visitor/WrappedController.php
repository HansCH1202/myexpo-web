<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Expo Wrapped ("Jejak expo-mu"). Hanya data milik pengguna yang login
 * (VisitorData::wrapped menyaring `user_id = @app_uid`). Akun penjual sudah
 * diarahkan keluar oleh KeepSellersOut. Selfie diambil dan digabung di browser,
 * tidak pernah dikirim ke server.
 */
class WrappedController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Pengunjung/Wrapped', [
            'event' => VisitorData::event(),
            'wrapped' => VisitorData::wrapped($user),
            'username' => $user->username,
        ]);
    }
}
