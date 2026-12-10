<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Profil publik bisnis: identitas, voucher, katalog, postingan. */
class BusinessController extends Controller
{
    public function __invoke(Request $request, string $slug): Response
    {
        $user = $request->user();
        $business = VisitorData::businesses($user, 'b.slug = ?', [$slug])[0] ?? null;
        if ($business === null) {
            // Halaman "bisnis tidak ditemukan" (slug salah atau disembunyikan panitia).
            return Inertia::render('Pengunjung/Bisnis', ['business' => null]);
        }

        $event = VisitorData::event();

        return Inertia::render('Pengunjung/Bisnis', [
            'business' => $business,
            'category' => collect(VisitorData::categories())->firstWhere('id', $business['categoryId']),
            'live' => $event['day'] !== null,
            'products' => VisitorData::products($user, 'p.business_id = ?', [$business['id']], 'p.sort_order, p.name'),
            'posts' => VisitorData::posts($user, 'po.business_id = ?', [$business['id']], 20),
            'vouchers' => VisitorData::vouchers($user, 'v.business_id = ?', [$business['id']]),
        ]);
    }
}
