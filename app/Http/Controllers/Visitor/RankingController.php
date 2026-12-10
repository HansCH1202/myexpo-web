<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Visitor\RankingRequest;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ranking: Popular Today (upvote hari ini) dan Stand Populer (check-in unik
 * hari ini). Hanya angka agregat (App\Services\Rules\Stats), di-cache 30 detik.
 */
class RankingController extends Controller
{
    public function __invoke(RankingRequest $request): Response
    {
        $user = $request->user();
        $categoryId = $request->validated('kategori');
        $categoryId = $categoryId === null ? null : (int) $categoryId;
        $ranking = VisitorRanking::boards($user, $categoryId, 100);
        $ids = array_column($ranking['popular'], 'productId');
        $event = VisitorData::event();

        return Inertia::render('Pengunjung/Ranking', [
            'filters' => ['kategori' => $categoryId],
            'categories' => VisitorData::categories(),
            'event' => $event,
            'live' => $event['day'] !== null,
            'ranking' => $ranking,
            'products' => $ids === [] ? [] : VisitorData::products($user, ...VisitorData::inIds('p.id', $ids)),
        ]);
    }
}
