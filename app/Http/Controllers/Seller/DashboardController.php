<?php

namespace App\Http\Controllers\Seller;

use App\Services\Rules\Stats;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Inertia\Response;

/**
 * Ringkasan penjual: angka ASLI dari database (bukan statistik dummy versi demo).
 * Kunjungan profil & klik berbagi belum dicatat di skema, jadi tidak ditampilkan.
 */
class DashboardController extends SellerController
{
    public function index(Request $request): Response
    {
        // Nilai dari URL hanya dicocokkan dengan daftar tab buatan server; selain itu = tab bawaan.
        $picked = (string) $request->query('periode', '');

        $data = AppDb::asUser($this->seller($request), function ($db) use ($picked) {
            $stats = Stats::myBusiness($db);
            $today = Stats::myProductUpvotesToday($db);
            $products = array_map(fn ($p) => [
                'id' => $p['id'], 'name' => $p['name'], 'upvotes' => $p['upvotes'], 'upvotesToday' => $today[$p['id']] ?? 0, 'imageUrl' => $p['imageUrl'],
            ], ProductController::productsFor($db));

            $metrics = self::metrics($db, $picked);

            return [
                ...$metrics,
                'poll' => Stats::myLatestPoll($db),
                'stats' => [
                    'checkinsToday' => $stats['checkins_today'],
                    'checkinsTotal' => $stats['checkins_total'],
                    'upvotesToday' => $stats['upvotes_today'],
                    'upvotesTotal' => $stats['upvotes_total'],
                ],
                'products' => $products,
                'vouchers' => VoucherController::vouchersFor($db),
            ];
        });

        return $this->page($request, 'Penjual/Ringkasan', $data);
    }

    /**
     * Angka inti dashboard (kartu KPI, grafik, label peringkat, penjualan hari ini) untuk bisnis
     * di @app_biz. Dipakai dashboard penjual dan halaman Metrik admin/koordinator (baca saja).
     *
     * @return array{color: string, live: bool, period: array<string, mixed>, highlights: array<string, mixed>, sales: array<string, mixed>}
     */
    public static function metrics(ConnectionInterface $db, string $picked, int $recentLimit = 5): array
    {
        $business = self::businessFor($db);
        $productNames = array_column(
            $db->select('select id, name from products where business_id = @app_biz'),
            'name',
            'id',
        );

        $sales = $db->selectOne(
            'select count(*) as n, coalesce(sum(total), 0) as revenue, coalesce(sum(discount), 0) as discount
                 from sales where business_id = @app_biz and sold_on = ? and cancelled_at is null',
            [Jakarta::today()],
        );
        // Transaksi terakhir hari ini (milik sendiri, tanpa yang dibatalkan); hanya kolom yang ditampilkan di kartu.
        $recent = array_map(fn (array $sale) => [
            'id' => $sale['id'],
            'total' => $sale['total'],
            'discount' => $sale['discount'],
            'isBundle' => $sale['isBundle'],
            'createdAt' => $sale['createdAt'],
            'items' => array_map(fn ($i) => ['productName' => $i['productName'], 'quantity' => $i['quantity']], $sale['items']),
        ], array_slice(array_values(array_filter(
            CashierController::salesToday($db),
            fn (array $sale) => $sale['cancelledAt'] === null,
        )), 0, $recentLimit));

        return [
            'color' => collect(self::categories($db))->firstWhere('id', $business['categoryId'])['color'] ?? 'blue',
            'live' => self::eventLive($db),
            'period' => self::period($db, $picked),
            'highlights' => self::highlights($db, $business['id'], $productNames),
            'sales' => [
                'count' => (int) $sales->n,
                'revenue' => (int) $sales->revenue,
                'discount' => (int) $sales->discount,
                'recent' => $recent,
            ],
        ];
    }

    /** Batas peringkat yang dianggap "Stand Populer" / "Produk Favorit" (sama dengan papan ranking). */
    private const HIGHLIGHT_TOP = 10;

    /**
     * Label di pojok kanan grafik: stan ini masuk papan Stand Populer (check-in unik hari ini) dan
     * produk mana yang masuk Popular Today (upvote hari ini). Agregat publik; hanya data bisnis
     * sendiri yang dikirim ke browser.
     *
     * @param  array<string, string>  $productNames  id => nama produk milik sendiri
     * @return array{standRank: int|null, favoriteProducts: list<array{name: string, rank: int}>}
     */
    private static function highlights(ConnectionInterface $db, string $businessId, array $productNames): array
    {
        $standRank = null;
        foreach (Stats::crowdedToday($db, self::HIGHLIGHT_TOP) as $i => $row) {
            if ($row->business_id === $businessId) {
                $standRank = $i + 1;
                break;
            }
        }

        $favorite = [];
        foreach (Stats::popularToday($db, null, self::HIGHLIGHT_TOP) as $i => $row) {
            if (isset($productNames[$row->product_id])) {
                $favorite[] = ['name' => $productNames[$row->product_id], 'rank' => $i + 1];
            }
        }

        return ['standRank' => $standRank, 'favoriteProducts' => $favorite];
    }

    /**
     * Tab periode dashboard + angka KPI untuk tab yang dipilih (dan pembandingnya).
     *
     * Sebelum/sesudah acara: Semua, Hari ini, Minggu lalu (7 hari terakhir).
     * Saat acara: Semua (Hari 1 s.d. hari ini), Hari 1..N (hari yang belum tiba dikunci).
     *
     * Grafik: tab satu hari = per jam; tab rentang = per hari (Semua sebelum acara: 21 hari terakhir).
     *
     * @return array<string, mixed>
     */
    private static function period(ConnectionInterface $db, string $picked): array
    {
        $today = CarbonImmutable::parse(Jakarta::today());
        $event = $db->selectOne('select starts_on, ends_on from events where id = 1');
        $start = CarbonImmutable::parse($event->starts_on);
        $length = (int) $start->diffInDays(CarbonImmutable::parse($event->ends_on)) + 1;
        $live = $today->betweenIncluded($start, CarbonImmutable::parse($event->ends_on));
        $day = $live ? (int) $start->diffInDays($today) + 1 : null;
        $date = fn (CarbonImmutable $d) => $d->toDateString();

        // [label, tanggal awal (null = sejak awal), tanggal akhir, catatan, pembanding [awal, akhir, label] | null]
        $ranges = [];
        if ($day !== null) {
            $ranges['event'] = ['Semua', $date($start), $date($today), 'Semua hari acara', null];
            for ($i = 1; $i <= $length; $i++) {
                $d = $start->addDays($i - 1);
                $ranges["day-{$i}"] = ["Hari {$i}", $date($d), $date($d), "Hari {$i} acara",
                    $i > 1 ? [$date($d->subDay()), $date($d->subDay()), 'Hari '.($i - 1)] : null];
            }
            $default = "day-{$day}";
        } else {
            $ranges['all'] = ['Semua', null, $date($today), 'Sejak awal', null];
            $ranges['today'] = ['Hari ini', $date($today), $date($today), 'Hari ini',
                [$date($today->subDay()), $date($today->subDay()), 'kemarin']];
            $ranges['week'] = ['Minggu lalu', $date($today->subDays(6)), $date($today), '7 hari terakhir',
                [$date($today->subDays(13)), $date($today->subDays(7)), '7 hari sebelumnya']];
            $default = 'week';
        }

        $isOpen = fn (string $key) => ! str_starts_with($key, 'day-') || (int) substr($key, 4) <= $day;
        $value = isset($ranges[$picked]) && $isOpen($picked) ? $picked : $default;
        [, $from, $to, $note, $prev] = $ranges[$value];
        $chartFrom = $from ?? $date($today->subDays(20));
        $hourly = $chartFrom === $to;
        $activity = Stats::myActivity($db, $chartFrom, $to, $hourly);
        $shares = Stats::myShares($db, $from, $to);

        return [
            'value' => $value,
            'options' => array_map(
                fn ($key, $r) => ['value' => $key, 'label' => $r[0], 'disabled' => ! $isOpen($key)],
                array_keys($ranges),
                $ranges,
            ),
            'note' => $note,
            'total' => Stats::myRange($db, $from, $to),
            'prev' => $prev === null ? null : Stats::myRange($db, $prev[0], $prev[1]),
            'prevLabel' => $prev[2] ?? null,
            'slots' => $hourly
                ? self::hourSlots($activity, $value === 'today' ? 'Hari ini' : $ranges[$value][0])
                : self::daySlots($activity, CarbonImmutable::parse($chartFrom), CarbonImmutable::parse($to), $today, $day !== null ? $start : null),
            'share' => [
                'shares' => $shares['shares'],
                'rows' => array_map(fn ($key, $label) => ['key' => $key, 'label' => $label, 'value' => $shares['visits'][$key] ?? 0], array_keys(self::SHARE_ROWS), self::SHARE_ROWS),
            ],
        ];
    }

    /** Asal kunjungan profil yang datang lewat tautan (lihat App\Services\Rules\Visits). */
    private const SHARE_ROWS = [
        'profil' => 'Dari profil',
        'produk' => 'Dari produk',
        'postingan' => 'Dari postingan',
        'instagram' => 'Instagram',
        'whatsapp' => 'WhatsApp',
    ];

    /**
     * Slot per jam: 08.00–14.00 (acara buka 08.00–13.30), diperlebar bila ada aktivitas di luar jam itu.
     *
     * @param  array<string, array<string, int>>  $activity
     * @return list<array{key: string, label: string, title: string, values: array<string, int>}>
     */
    private static function hourSlots(array $activity, string $dayLabel): array
    {
        $hours = array_map('intval', array_keys($activity));
        $first = min([8, ...$hours]);
        $last = max([14, ...$hours]);
        // Maksimal 17 batang. Pangkas dulu jam kosong di ujung akhir (bawaan 14.00), supaya
        // aktivitas dini hari tetap tampil; bila aktivitasnya sendiri lebih dari 17 jam,
        // jam paling awal yang dibuang.
        if ($last - $first > 16) {
            $last = max($hours === [] ? 14 : max($hours), $first + 16);
            $first = max($first, $last - 16);
        }
        $slots = [];
        for ($h = $first; $h <= $last; $h++) {
            $label = sprintf('%02d.00', $h);
            $slots[] = ['key' => (string) $h, 'label' => $label, 'title' => "{$dayLabel} pukul {$label}", 'values' => self::values($activity[(string) $h] ?? [])];
        }

        return $slots;
    }

    /**
     * Slot per tanggal dari $from sampai $to.
     *
     * @param  array<string, array<string, int>>  $activity
     * @return list<array{key: string, label: string, title: string, values: array<string, int>}>
     */
    private static function daySlots(array $activity, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $today, ?CarbonImmutable $eventStart): array
    {
        $slots = [];
        for ($d = $from; $d->lte($to); $d = $d->addDay()) {
            $key = $d->toDateString();
            $eventDay = $eventStart !== null ? (int) $eventStart->diffInDays($d) + 1 : null;
            $slots[] = [
                'key' => $key,
                'label' => $eventDay !== null ? "Hari {$eventDay}" : ($d->equalTo($today) ? 'Hari ini' : $d->locale('id')->translatedFormat('j M')),
                'title' => $d->locale('id')->translatedFormat('l, j F Y').($d->equalTo($today) ? ' (hari ini)' : ''),
                'values' => self::values($activity[$key] ?? []),
            ];
        }

        return $slots;
    }

    /**
     * @param  array<string, int>  $row
     * @return array<string, int>
     */
    private static function values(array $row): array
    {
        return array_combine(Stats::SERIES, array_map(fn ($k) => $row[$k] ?? 0, Stats::SERIES));
    }
}
