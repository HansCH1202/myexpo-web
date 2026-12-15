<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Visitor\ExploreRequest;
use Inertia\Inertia;
use Inertia\Response;

/** Jelajahi: cari produk/bisnis/kode stan + filter kategori, 10 produk per halaman. Tamu boleh melihat. */
class ExploreController extends Controller
{
    /** Jumlah produk maksimal per halaman Jelajahi (HP dan layar lebar). */
    private const PER_PAGE = 10;

    /** Jumlah brand maksimal di hasil pencarian. */
    private const MAX_BRANDS = 8;

    public function __invoke(ExploreRequest $request): Response
    {
        $query = trim((string) $request->validated('q', ''));
        $categoryId = $request->validated('kategori');
        $categoryId = $categoryId === null ? null : (int) $categoryId;

        $where = ['true'];
        $bindings = [];
        if ($categoryId !== null) {
            $where[] = 'b.category_id = ?';
            $bindings[] = $categoryId;
        }
        if ($query !== '') {
            // Wildcard LIKE di-escape supaya input "%" atau "_" dicari apa adanya.
            // Collation kolom teks tidak peka huruf besar; stand_code ber-collation
            // biner sehingga dibandingkan dalam huruf besar.
            $like = '%'.addcslashes($query, '\\%_').'%';
            $where[] = "(p.name like ? or b.name like ? or c.name like ? or coalesce(b.stand_code, '') like upper(?))";
            array_push($bindings, $like, $like, $like, $like);
        }

        // Brand yang cocok dengan kata kunci (nama atau kode stan), termasuk brand yang belum
        // punya produk. Hanya saat mencari; bisnis tersembunyi tidak ikut (VisitorData::businesses).
        $businesses = [];
        if ($query !== '') {
            $brandWhere = "(b.name like ? or coalesce(b.stand_code, '') like upper(?))";
            $brandBindings = [$like, $like];
            if ($categoryId !== null) {
                $brandWhere .= ' and b.category_id = ?';
                $brandBindings[] = $categoryId;
            }
            $businesses = array_slice(VisitorData::businesses($request->user(), $brandWhere, $brandBindings), 0, self::MAX_BRANDS);
        }

        $condition = implode(' and ', $where);
        $total = VisitorData::countProducts($request->user(), $condition, $bindings);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        // Halaman di luar batas (mis. setelah filter mengecil) ditampilkan sebagai halaman terakhir.
        $page = min((int) $request->validated('halaman', 1), $lastPage);

        // 10 produk terpopuler tampil paling depan sesuai peringkatnya, sisanya urut kode stan.
        $popular = VisitorData::popularOrder();
        $orderBy = 'b.stand_code, p.sort_order, p.name';
        if ($popular !== []) {
            $orderBy = 'case p.id '.implode(' ', array_map(fn (int $i) => 'when ? then '.$i, array_keys($popular)))
                .' else '.count($popular).' end, '.$orderBy;
        }

        return Inertia::render('Pengunjung/Jelajahi', [
            'filters' => ['q' => $query, 'kategori' => $categoryId],
            'live' => VisitorData::event()['day'] !== null,
            'categories' => VisitorData::categories(),
            'businesses' => $businesses,
            'vouchers' => VisitorData::voucherPreview($request->user()),
            'products' => VisitorData::products(
                $request->user(),
                $condition,
                [...$bindings, ...$popular],
                $orderBy,
                limit: self::PER_PAGE,
                offset: ($page - 1) * self::PER_PAGE,
            ),
            'pagination' => ['page' => $page, 'perPage' => self::PER_PAGE, 'total' => $total, 'lastPage' => $lastPage],
        ]);
    }
}
