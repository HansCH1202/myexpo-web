<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Visitor\TrackVisitRequest;
use App\Services\Rules\Visits;
use App\Support\AppDb;
use Illuminate\Http\Response;

/**
 * Dikirim halaman profil bisnis setelah tampil di browser (bukan saat server merender),
 * jadi bot yang tidak menjalankan JavaScript tidak ikut terhitung.
 */
class TrackController extends Controller
{
    public function view(TrackVisitRequest $request, string $slug): Response
    {
        AppDb::asUser($request->user(), fn ($db) => Visits::recordView(
            $db, $slug, $this->visitor($request), $request->validated('source'),
        ));

        return response()->noContent();
    }

    public function share(TrackVisitRequest $request, string $slug): Response
    {
        AppDb::asUser($request->user(), fn ($db) => Visits::recordShare(
            $db, $slug, $this->visitor($request), $request->validated('source'),
        ));

        return response()->noContent();
    }

    /** Akun yang login, atau sesi browser untuk tamu (di-HMAC sebelum disimpan). */
    private function visitor(TrackVisitRequest $request): string
    {
        $user = $request->user();

        return $user !== null ? 'u:'.$user->getAuthIdentifier() : 's:'.$request->session()->getId();
    }
}
