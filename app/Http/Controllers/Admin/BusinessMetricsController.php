<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Seller\DashboardController;
use App\Http\Controllers\Visitor\VisitorData;
use App\Support\AppDb;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Metrik satu bisnis (kartu KPI, grafik aktivitas, riwayat transaksi hari ini), sama dengan
 * dashboard penjualnya. Admin & koordinator HANYA melihat: dibaca dalam transaksi READ ONLY
 * (AppDb::asStaffViewingBusiness), tanpa aksi ubah. Penjual, pengunjung, tamu ditolak.
 */
class BusinessMetricsController extends Controller
{
    /** Jumlah transaksi terakhir hari ini yang ditampilkan di riwayat. */
    private const RECENT_SALES = 20;

    public function show(Request $request, string $business): Response
    {
        $user = AdminAccess::staff($request);
        // Nilai dari URL hanya dicocokkan dengan daftar tab buatan server; selain itu = tab bawaan.
        $picked = (string) $request->query('periode', '');

        $data = AppDb::asStaffViewingBusiness($user, $business, function (ConnectionInterface $db) use ($picked) {
            $b = $db->selectOne(
                'select b.id, b.name, b.slug, b.stand_code, b.logo_path, b.is_hidden
                 from businesses b where b.id = @app_biz',
            );
            if ($b === null) {
                abort(404, 'Bisnis tidak ditemukan.');
            }

            return [
                'business' => [
                    'id' => $b->id,
                    'name' => $b->name,
                    'slug' => $b->slug,
                    'standCode' => $b->stand_code,
                    'isHidden' => (bool) $b->is_hidden,
                    'logoUrl' => VisitorData::imageUrl($b->logo_path),
                ],
                ...DashboardController::metrics($db, $picked, self::RECENT_SALES),
            ];
        });

        return Inertia::render('Admin/Metrik', $data);
    }
}
