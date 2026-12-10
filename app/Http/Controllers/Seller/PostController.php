<?php

namespace App\Http\Controllers\Seller;

use App\Http\Requests\Seller\StorePostRequest;
use App\Services\Images;
use App\Services\Rules\Posts;
use App\Services\Rules\Stats;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;

class PostController extends SellerController
{
    public function index(Request $request): Response
    {
        $data = AppDb::asUser($this->seller($request), function ($db) {
            $business = self::businessFor($db);
            $posts = $db->select(
                'select id, caption, image_path, product_id, poll_question, created_at, hidden_at, hidden_reason
                 from posts where business_id = @app_biz and deleted_at is null order by created_at desc limit 50',
            );
            $options = [];
            foreach ($db->select(
                'select o.post_id, o.label from poll_options o
                 join posts p on p.id = o.post_id
                 where p.business_id = @app_biz and p.deleted_at is null order by o.position',
            ) as $o) {
                $options[$o->post_id][] = $o->label;
            }

            return [
                'business' => $business,
                'category' => collect(self::categories($db))->firstWhere('id', $business['categoryId']),
                'products' => ProductController::productsFor($db),
                // Postingan yang dihapus tetap terhitung (kuota tidak kembali).
                'usedToday' => (int) $db->selectOne(
                    'select count(*) as n from posts where business_id = @app_biz and posted_on = ?',
                    [Jakarta::today()],
                )->n,
                'posts' => array_map(fn ($p) => [
                    'id' => $p->id,
                    'caption' => $p->caption,
                    'imageUrl' => Images::url($p->image_path),
                    'productId' => $p->product_id,
                    'pollQuestion' => $p->poll_question,
                    'pollOptions' => $options[$p->id] ?? [],
                    'votes' => $p->poll_question
                        ? array_sum(array_map(fn ($r) => $r->votes, Stats::pollResults($db, $p->id)))
                        : 0,
                    'createdAt' => Jakarta::iso($p->created_at),
                    'hiddenAt' => Jakarta::iso($p->hidden_at),
                    'hiddenReason' => $p->hidden_reason,
                ], $posts),
            ];
        });

        return $this->page($request, 'Penjual/Postingan', $data);
    }

    public function store(StorePostRequest $request): RedirectResponse
    {
        $businessId = $this->businessId($request);
        $v = $request->validated();
        $image = $request->file('image') ? Images::store($request->file('image'), $businessId, 'post') : null;

        try {
            // Posts::create: bisnis = @app_biz, kuota 3/hari, produk harus milik bisnis sendiri.
            // hidden_at/hidden_reason tidak pernah ditulis dari sini (hanya admin).
            AppDb::asUser($this->seller($request), fn ($db) => Posts::create($db, [
                'caption' => $v['caption'],
                'image_path' => $image,
                'product_id' => $v['product_id'],
                'poll_question' => $v['poll_question'],
            ], $v['poll_question'] ? $v['poll_options'] : []));
        } catch (\Throwable $e) {
            Images::delete($image, $businessId);
            throw $e;
        }

        return back()->with('success', 'Postingan terbit');
    }

    public function destroy(Request $request, string $post): RedirectResponse
    {
        $image = AppDb::asUser($this->seller($request), fn ($db) => Posts::delete($db, $post));
        Images::delete($image, $this->businessId($request));

        return back()->with('success', 'Postingan dihapus. Kuota hari ini tidak kembali.');
    }
}
