<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StandLayout;
use App\Support\AppDb;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Peta stan: denah (resources/js/lib/layout.ts) + daftar bisnis yang tampil. */
class MapController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $stand = $request->query('stan');
        $stand = is_string($stand) && preg_match(StandLayout::CODE_REGEX, strtoupper($stand)) ? strtoupper($stand) : null;
        $event = VisitorData::event();
        $batch = (int) $request->query('batch');

        $productNames = [];
        $rows = AppDb::asUser($user, fn (ConnectionInterface $db) => $db->select('select p.business_id, p.name
            from products p join businesses b on b.id = p.business_id
            where b.is_hidden = 0 order by p.sort_order, p.name'));
        foreach ($rows as $row) {
            $productNames[$row->business_id][] = $row->name;
        }

        return Inertia::render('Pengunjung/Peta', [
            'initialStand' => $stand,
            'businesses' => VisitorData::businesses($user, 'b.stand_code is not null'),
            'categories' => VisitorData::categories(),
            'productNames' => (object) $productNames,
            'live' => $event['day'] !== null,
            // Tab yang dibuka: dari tautan (?batch=2), selain itu batch yang berjualan hari ini.
            'initialBatch' => in_array($batch, [1, 2], true) ? $batch : StandLayout::batchForDay($event['day']),
            'batchDays' => self::batchDays($event['startsOn']),
        ]);
    }

    /**
     * Tanggal jualan per batch: Batch 1 = hari ke-1 & 2, Batch 2 = hari ke-3 & 4.
     *
     * @return array<int, array{from: string, to: string}>
     */
    private static function batchDays(string $startsOn): array
    {
        $start = CarbonImmutable::parse($startsOn);

        return [
            1 => ['from' => $start->toDateString(), 'to' => $start->addDays(1)->toDateString()],
            2 => ['from' => $start->addDays(2)->toDateString(), 'to' => $start->addDays(3)->toDateString()],
        ];
    }
}
