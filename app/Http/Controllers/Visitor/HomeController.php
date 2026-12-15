<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Beranda: banner acara, Passport, pintasan, ranking ringkas, feed postingan. */
class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $posts = VisitorData::posts($user);
        $ranking = VisitorRanking::boards($user, null, 5);
        // Kartu banner (tumpukan 3): Popular Today dulu, lalu produk lain (yang ada fotonya didahulukan,
        // urut upvote hari ini; total sepanjang acara hanya untuk penjual).
        $featured = array_slice(array_values(array_unique(array_filter([
            ...array_column($ranking['popular'], 'productId'),
            ...array_column(VisitorData::products(
                $user,
                'true',
                [],
                '(p.image_path is null), (select count(*) from upvotes u where u.product_id = p.id and u.upvote_on = @app_today) desc, p.name',
                3,
            ), 'id'),
        ]))), 0, 3);
        $productIds = array_values(array_unique(array_filter([
            ...$featured,
            ...array_column($posts, 'productId'),
            ...array_column($ranking['popular'], 'productId'),
        ])));
        $vouchers = VisitorData::vouchers($user);
        $claimable = array_values(array_filter($vouchers, fn ($v) => $v['mine'] === null && ! $v['soldOut'] && ! $v['notStarted'] && ! $v['ended']));
        // Logo bisnis untuk tumpukan logo di kartu pintasan: hanya nama + logo (data publik).
        $businesses = array_column(VisitorData::businesses($user), null, 'slug');
        $logo = fn (array $b): array => ['name' => $b['name'], 'logoUrl' => $b['logoUrl']];
        $voucherLogos = array_map(
            fn (string $slug) => $logo($businesses[$slug]),
            array_slice(array_values(array_filter(
                // Bisnis yang memang memberi voucher (belum berakhir), tidak hanya yang bisa diklaim sekarang.
                array_unique(array_map(fn ($v) => $v['business']['slug'], array_filter($vouchers, fn ($v) => ! $v['ended']))),
                fn (string $slug) => isset($businesses[$slug]),
            )), 0, 3),
        );

        return Inertia::render('Pengunjung/Beranda', [
            'event' => VisitorData::event(),
            'categories' => VisitorData::categories(),
            'passport' => VisitorData::passport($user),
            'posts' => $posts,
            'products' => $productIds === [] ? [] : VisitorData::products($user, ...VisitorData::inIds('p.id', $productIds)),
            'ranking' => $ranking,
            'featured' => $featured,
            'claimable' => count($claimable),
            'vouchers' => VisitorData::voucherPreview($user, $vouchers),
            'logos' => [
                'vouchers' => $voucherLogos,
                'businesses' => array_map($logo, array_slice(array_values($businesses), 0, 3)),
            ],
            'stats' => VisitorRanking::catalogStats(),
        ]);
    }
}
