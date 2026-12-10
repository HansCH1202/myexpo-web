<?php

namespace App\Http\Controllers\Visitor;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StandLayout;
use App\Http\Requests\Visitor\CheckInRequest;
use App\Services\Rules\CheckIns;
use App\Support\AppDb;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman tujuan QR stan (/c/AF2?t=...) dan pemindai QR.
 *
 * Check-in dicatat lewat tombol (POST), bukan saat halaman dibuka, supaya
 * pratinjau tautan di aplikasi chat atau prefetch browser tidak ikut mencatat.
 * Token QR TIDAK pernah dibaca dari database ke browser: halaman hanya
 * mengembalikan token yang sudah ada di tautan QR, dan kecocokannya diperiksa
 * CheckIns::checkIn (juga: hanya hari acara, bukan stan sendiri, bisnis tidak
 * tersembunyi, satu check-in per stan per hari).
 */
class CheckInController extends Controller
{
    public function scan(): Response
    {
        return Inertia::render('Pengunjung/Pindai');
    }

    public function show(Request $request, string $stand): Response
    {
        $stand = strtoupper($stand);
        $user = $request->user();
        // Slot yang sama bisa dipakai brand lain di batch lain: tampilkan brand batch hari ini.
        $batch = StandLayout::batchForDay(VisitorData::event()['day']);
        $business = VisitorData::businesses($user, 'b.stand_code = ? and b.batch in (?, 3)', [$stand, $batch])[0] ?? null;
        $token = $request->query('t');

        return Inertia::render('Pengunjung/Checkin', [
            'standCode' => $stand,
            'business' => $business ? ['name' => $business['name'], 'slug' => $business['slug']] : null,
            'token' => is_string($token) ? mb_substr($token, 0, 128) : '',
            'result' => $request->session()->get('checkin'),
            'error' => $request->session()->get('checkinError'),
            'event' => VisitorData::event(),
            'passport' => VisitorData::passport($user),
        ]);
    }

    public function store(CheckInRequest $request, string $stand): RedirectResponse
    {
        $stand = strtoupper($stand);

        try {
            $result = AppDb::asUser($request->user(), fn (ConnectionInterface $db) => CheckIns::checkIn(
                $db, $stand, (string) $request->validated('token'),
            ));
        } catch (BusinessRuleException $e) {
            return redirect()->route('checkin.show', ['stand' => $stand])->with('checkinError', $e->getMessage());
        }

        if ($result['status'] === 'new') {
            VisitorData::forgetCrowded();
        }

        $slug = VisitorData::businesses($request->user(), 'b.id = ?', [$result['business_id']])[0]['slug'] ?? null;

        return redirect()->route('checkin.show', ['stand' => $stand])->with('checkin', [
            'status' => $result['status'] === 'new' ? 'new' : 'already',
            'standCode' => $result['stand_code'],
            'businessName' => $result['business_name'],
            'slug' => $slug,
        ]);
    }
}
