<?php

namespace App\Http\Controllers\Seller;

use App\Exceptions\BusinessRuleException;
use App\Http\Requests\Seller\SaveProductRequest;
use App\Http\Requests\Seller\UpdateProductFlagsRequest;
use App\Services\Images;
use App\Services\LinkPreview;
use App\Services\Rules\Stats;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ProductController extends SellerController
{
    /**
     * Produk bisnis sendiri (tipe `Product` + jumlah upvote).
     *
     * @return list<array<string, mixed>>
     */
    public static function productsFor(ConnectionInterface $db): array
    {
        $rows = $db->select(
            "select id, business_id, name, coalesce(description, '') as description, price, image_path, is_available, demo_url
             from products where business_id = @app_biz order by sort_order, created_at",
        );
        $upvotes = Stats::productUpvoteCounts($db, array_map(fn ($p) => $p->id, $rows));

        return array_map(fn ($p) => [
            'id' => $p->id,
            'businessId' => $p->business_id,
            'name' => $p->name,
            'description' => $p->description,
            'price' => (int) $p->price,
            'isAvailable' => (bool) $p->is_available,
            'imageUrl' => Images::url($p->image_path),
            'demoUrl' => $p->demo_url,
            'upvotes' => $upvotes[$p->id] ?? 0,
        ], $rows);
    }

    /**
     * Peringkat "Terpopuler" hari ini (10 besar upvote, sama dengan label di sisi pengunjung),
     * hanya untuk produk milik sendiri. Agregat publik; produk bisnis lain tidak dikirim.
     *
     * @param  list<string>  $ownIds
     * @return array<string, int> id produk => peringkat
     */
    private static function popularRanks(ConnectionInterface $db, array $ownIds): array
    {
        $own = array_flip($ownIds);
        $ranks = [];
        foreach (Stats::popularToday($db, null, 10) as $i => $row) {
            if (isset($own[$row->product_id])) {
                $ranks[$row->product_id] = $i + 1;
            }
        }

        return $ranks;
    }

    public function index(Request $request): Response
    {
        $data = AppDb::asUser($this->seller($request), function ($db) {
            $business = self::businessFor($db);
            $products = self::productsFor($db);

            return [
                'business' => $business,
                'category' => collect(self::categories($db))->firstWhere('id', $business['categoryId']),
                'products' => $products,
                'popular' => self::popularRanks($db, array_column($products, 'id')),
                'live' => self::eventLive($db),
                'isDemoBrand' => self::isDemoBrand($db),
            ];
        });

        return $this->page($request, 'Penjual/Produk', $data);
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $businessId = $this->businessId($request);
        $v = $request->validated();
        $demoUrl = $v['is_demo'] ? $v['demo_url'] : null;
        if ($demoUrl !== null) {
            AppDb::asUser($this->seller($request), fn ($db) => self::assertDemoBrand($db));
            // Gambar produk demo = gambar preview web-nya (diambil server, lihat LinkPreview).
            $image = LinkPreview::imageFor($demoUrl, $businessId);
        } else {
            $image = $request->file('image') ? Images::store($request->file('image'), $businessId, 'produk') : null;
        }

        try {
            AppDb::asUser($this->seller($request), function ($db) use ($v, $image, $request, $demoUrl) {
                // Kunci baris bisnis supaya dua produk baru serentak tidak mendapat urutan yang sama.
                $db->selectOne('select id from businesses where id = @app_biz for update');
                $next = (int) $db->selectOne(
                    'select coalesce(max(sort_order) + 1, 0) as n from products where business_id = @app_biz',
                )->n;
                $now = Jakarta::nowUtc();
                $db->insert(
                    'insert into products (id, business_id, name, description, price, image_path, demo_url, is_available, sort_order, created_at, updated_at)
                     values (?, @app_biz, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $v['name'], $v['description'] ?: null, $demoUrl === null ? $v['price'] : 0, $image, $demoUrl,
                        (int) $request->boolean('is_available', true), $next, $now, $now],
                );
            });
        } catch (\Throwable $e) {
            Images::delete($image, $businessId);
            throw $e;
        }

        return back()->with('success', 'Produk ditambahkan');
    }

    public function update(SaveProductRequest $request, string $product): RedirectResponse
    {
        $businessId = $this->businessId($request);
        $v = $request->validated();
        $user = $this->seller($request);
        $demoUrl = $v['is_demo'] ? $v['demo_url'] : null;
        $current = AppDb::asUser($user, function ($db) use ($product, $demoUrl) {
            $row = self::own($db, $product);
            if ($demoUrl !== null) {
                self::assertDemoBrand($db);
            }

            return $row;
        });

        // Produk demo: ambil ulang gambar preview hanya bila link berubah (atau belum ada gambar).
        $refetch = $demoUrl !== null && ($demoUrl !== $current->demo_url || $current->image_path === null);
        $new = match (true) {
            $refetch => LinkPreview::imageFor($demoUrl, $businessId),
            $demoUrl === null && $request->file('image') !== null => Images::store($request->file('image'), $businessId, 'produk'),
            default => null,
        };
        try {
            $oldPath = AppDb::asUser($user, function ($db) use ($v, $product, $new, $request, $demoUrl, $refetch) {
                $old = self::own($db, $product)->image_path;
                $path = match (true) {
                    $refetch => $new,
                    $demoUrl !== null => $old,
                    default => $new ?? ($request->boolean('remove_image') ? null : $old),
                };
                $db->update(
                    'update products set name = ?, description = ?, price = ?, image_path = ?, demo_url = ?, is_available = ?, updated_at = ?
                     where id = ? and business_id = @app_biz',
                    [$v['name'], $v['description'] ?: null, $demoUrl === null ? $v['price'] : 0, $path, $demoUrl,
                        (int) $request->boolean('is_available', true), Jakarta::nowUtc(), $product],
                );

                return $path === $old ? null : $old;
            });
        } catch (\Throwable $e) {
            Images::delete($new, $businessId);
            throw $e;
        }
        Images::delete($oldPath, $businessId);

        return back()->with('success', 'Produk diperbarui');
    }

    public function flags(UpdateProductFlagsRequest $request, string $product): RedirectResponse
    {
        $message = AppDb::asUser($this->seller($request), function ($db) use ($request, $product) {
            $row = self::own($db, $product);
            if ($request->has('is_available')) {
                $db->update(
                    'update products set is_available = ?, updated_at = ? where id = ? and business_id = @app_biz',
                    [(int) $request->boolean('is_available'), Jakarta::nowUtc(), $product],
                );

                return $request->boolean('is_available') ? 'Produk ditandai tersedia' : 'Produk ditandai habis';
            }
            if ($move = $request->validated('move')) {
                // Tukar posisi dengan tetangga; urutan dinormalkan dulu supaya tidak ada nilai kembar.
                $ids = array_map(fn ($p) => $p->id, $db->select(
                    'select id from products where business_id = @app_biz order by sort_order, created_at for update',
                ));
                $i = array_search($row->id, $ids, true);
                $j = $move === 'up' ? $i - 1 : $i + 1;
                if ($j >= 0 && $j < count($ids)) {
                    [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
                    foreach ($ids as $pos => $id) {
                        $db->update(
                            'update products set sort_order = ? where id = ? and business_id = @app_biz',
                            [$pos, $id],
                        );
                    }
                }

                return 'Urutan produk diubah';
            }

            return 'Tidak ada perubahan';
        });

        return back()->with('success', $message);
    }

    public function destroy(Request $request, string $product): RedirectResponse
    {
        $businessId = $this->businessId($request);
        $path = AppDb::asUser($this->seller($request), function ($db) use ($product) {
            $row = self::own($db, $product);
            if ($db->delete('delete from products where id = ? and business_id = @app_biz', [$product]) === 0) {
                throw new NotFoundHttpException('Produk tidak ditemukan.');
            }

            return $row->image_path;
        });
        Images::delete($path, $businessId);

        return back()->with('success', 'Produk dihapus');
    }

    private static function own(ConnectionInterface $db, string $id): object
    {
        $row = Str::isUuid($id) ? $db->selectOne(
            'select id, image_path, demo_url from products where id = ? and business_id = @app_biz for update',
            [$id],
        ) : null;
        if ($row === null) {
            throw new NotFoundHttpException('Produk tidak ditemukan.');
        }

        return $row;
    }

    /** Bisnis sendiri berkategori Demo Apps (kategori 1 atau 2). */
    private static function isDemoBrand(ConnectionInterface $db): bool
    {
        return $db->selectOne(
            "select 1 as ok from businesses b join categories c on c.id in (b.category_id, b.category2_id)
             where b.id = @app_biz and c.slug = 'demo-apps'",
        ) !== null;
    }

    private static function assertDemoBrand(ConnectionInterface $db): void
    {
        if (! self::isDemoBrand($db)) {
            throw new BusinessRuleException('Produk demo hanya untuk brand kategori Demo Apps.');
        }
    }
}
