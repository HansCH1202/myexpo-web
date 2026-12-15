<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use App\Services\Rules\Vouchers;
use App\Support\AppDb;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Aktivitas (Expo Wrapped + Voucher Drop; Passport hanya di Beranda) dan klaim voucher.
 * Kuota, jadwal, dan "satu klaim per akun" dijaga Vouchers::claim
 * (baris voucher dikunci, jadi kuota tidak bisa terlampaui).
 */
class VoucherController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Pengunjung/Aktivitas', [
            'event' => VisitorData::event(),
            'vouchers' => VisitorData::vouchers($user),
            // Expo Wrapped tampil penuh di bawah banner (hanya data milik pengguna sendiri).
            'wrapped' => $user === null ? null : VisitorData::wrapped($user),
            'username' => $user?->username,
        ]);
    }

    public function claim(Request $request, string $voucher): RedirectResponse
    {
        AppDb::asUser($request->user(), fn (ConnectionInterface $db) => Vouchers::claim($db, $voucher));

        return back()->with('success', 'Voucher diklaim, kodenya ada di kartu');
    }
}
