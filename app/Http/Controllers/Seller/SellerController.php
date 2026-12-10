<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Images;
use App\Services\Rules\Businesses;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Dasar semua controller penjual.
 *
 * Bisnis yang disentuh SELALU bisnis milik akun yang login (@app_biz, dipasang
 * AppDb::asUser dari profil di server), tidak pernah id dari browser. MySQL tidak
 * punya RLS: setiap query penjual WAJIB menyaring `business_id = @app_biz`, dan
 * UPDATE/DELETE hanya menulis kolom yang memang boleh diubah penjual.
 */
abstract class SellerController extends Controller
{
    protected function seller(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        if ($user->profile()->role !== 'seller' || ! $user->profile()->businessId) {
            throw new HttpException(403, 'Hanya akun penjual yang bisa membuka halaman ini.');
        }

        return $user;
    }

    /** Id bisnis milik penjual yang login (dari profil di server). */
    protected function businessId(Request $request): string
    {
        return (string) $this->seller($request)->profile()->businessId;
    }

    /**
     * Data bisnis sendiri dalam bentuk tipe `Business` di resources/js/lib/types.ts.
     *
     * @return array<string, mixed>
     */
    protected static function businessFor(ConnectionInterface $db): array
    {
        $b = $db->selectOne(
            'select id, slug, name, category_id, category2_id,
                coalesce(tagline, \'\') as tagline, coalesce(description, \'\') as description,
                instagram, whatsapp, logo_path, banner_path, coalesce(stand_code, \'\') as stand_code,
                coalesce(zone, \'\') as zone, '.Businesses::standStatusTodaySql('businesses').' as stand_status,
                stand_status_updated_at, is_hidden
             from businesses where id = @app_biz',
        );
        if ($b === null) {
            throw new HttpException(404, 'Bisnis tidak ditemukan.');
        }

        return [
            'id' => $b->id,
            'slug' => $b->slug,
            'name' => $b->name,
            'categoryId' => (int) $b->category_id,
            'category2Id' => $b->category2_id === null ? null : (int) $b->category2_id,
            'tagline' => $b->tagline,
            'description' => $b->description,
            'instagram' => $b->instagram,
            'whatsapp' => $b->whatsapp,
            'logoUrl' => Images::url($b->logo_path),
            'bannerUrl' => Images::url($b->banner_path),
            'standCode' => $b->stand_code,
            'zone' => $b->zone,
            'standStatus' => $b->stand_status,
            'standStatusUpdatedAt' => Jakarta::iso($b->stand_status_updated_at),
            'isHidden' => (bool) $b->is_hidden,
        ];
    }

    /** @return list<array{id: int, slug: string, name: string, color: string}> */
    protected static function categories(ConnectionInterface $db): array
    {
        return array_map(fn ($c) => [
            'id' => (int) $c->id, 'slug' => $c->slug, 'name' => $c->name, 'color' => $c->color,
        ], $db->select('select id, slug, name, color from categories order by sort_order, id'));
    }

    protected static function eventLive(ConnectionInterface $db): bool
    {
        return (bool) $db->selectOne(
            'select ? between starts_on and ends_on as live from events where id = 1',
            [Jakarta::today()],
        )?->live;
    }

    /**
     * Render halaman penjual + data kecil untuk footer sidebar (status stan, nama bisnis).
     *
     * @param  array<string, mixed>  $props
     */
    protected function page(Request $request, string $component, array $props = []): Response
    {
        $user = $this->seller($request);
        $sidebar = AppDb::asUser($user, function ($db) {
            $b = self::businessFor($db);
            $color = $db->selectOne('select color from categories where id = ?', [$b['categoryId']])?->color;

            return [
                'name' => $b['name'],
                'standCode' => $b['standCode'],
                'zone' => $b['zone'],
                'logoUrl' => $b['logoUrl'],
                'standStatus' => $b['standStatus'],
                'standStatusUpdatedAt' => $b['standStatusUpdatedAt'],
                'color' => $color ?? 'blue',
            ];
        });

        $event = AppDb::asUser($user, fn ($db) => $db->selectOne(
            'select case when ? between starts_on and ends_on
                    then datediff(?, starts_on) + 1 end as day,
                datediff(ends_on, starts_on) + 1 as length
             from events where id = 1',
            [Jakarta::today(), Jakarta::today()],
        ));

        return Inertia::render($component, [
            ...$props,
            'sellerBusiness' => $sidebar,
            'sellerEvent' => ['day' => $event?->day === null ? null : (int) $event->day, 'length' => (int) $event?->length],
        ]);
    }
}
