<?php

namespace App\Http\Controllers\Visitor;

use App\Models\User;
use App\Support\AppDb;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Cache;

/**
 * Papan ranking pengunjung. Angka diambil dari agregat publik
 * (Stats::popularToday, Stats::crowdedToday) yang hanya mengembalikan id + jumlah, tanpa
 * identitas pengunjung, dan di-cache 30 detik (lihat VisitorData).
 */
final class VisitorRanking
{
    /**
     * @return array{popular: list<array{productId: string, votes: int}>, crowded: list<array{business: array<string, mixed>, checkins: int}>}
     */
    public static function boards(?User $user, ?int $categoryId, int $limit): array
    {
        // Hanya produk yang dapat upvote hari ini; belum ada upvote = papan kosong (empty state di halaman).
        $popular = array_slice(VisitorData::popularToday($categoryId), 0, min($limit, VisitorData::POPULAR_TOP));

        $crowdedRows = VisitorData::crowdedToday();
        $ids = array_column($crowdedRows, 'businessId');
        $businesses = $ids === [] ? [] : collect(VisitorData::businesses($user, ...VisitorData::inIds('b.id', $ids)))
            ->keyBy('id')->all();

        $crowded = [];
        foreach ($crowdedRows as $row) {
            $business = $businesses[$row['businessId']] ?? null;
            if ($business === null || ($categoryId !== null && $business['categoryId'] !== $categoryId)) {
                continue;
            }
            $crowded[] = ['business' => $business, 'checkins' => $row['checkins']];
            if (count($crowded) >= $limit) {
                break;
            }
        }

        return ['popular' => $popular, 'crowded' => $crowded];
    }

    /**
     * Jumlah produk & stan yang tampil (untuk pintasan beranda), di-cache.
     *
     * @return array{products: int, businesses: int}
     */
    public static function catalogStats(): array
    {
        return Cache::remember('visitor.catalog_stats', VisitorData::CACHE_SECONDS, fn () => AppDb::asUser(null, function (ConnectionInterface $db) {
            $row = $db->selectOne('select
                (select count(*) from products p join businesses b on b.id = p.business_id where b.is_hidden = 0) as products,
                (select count(*) from businesses b where b.is_hidden = 0) as businesses');

            return ['products' => (int) $row->products, 'businesses' => (int) $row->businesses];
        }));
    }
}
