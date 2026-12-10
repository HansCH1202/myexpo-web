<?php

namespace App\Services\Rules;

use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Angka agregat (dulu fungsi popular_today, crowded_today, product_upvote_counts,
 * poll_results, my_business_stats, my_product_upvotes_today).
 * Hanya mengembalikan angka, tanpa identitas pengunjung.
 */
final class Stats
{
    /**
     * Popular Today: upvote yang masuk hari ini (WIB), bisnis tidak disembunyikan.
     *
     * @return list<object{product_id: string, upvotes: int}>
     */
    public static function popularToday(ConnectionInterface $db, ?int $categoryId = null, int $limit = 10): array
    {
        return self::ints($db->select(
            'select u.product_id, count(*) as upvotes
             from upvotes u
             join products p on p.id = u.product_id
             join businesses b on b.id = p.business_id
             where u.upvote_on = ? and b.is_hidden = 0 and (? is null or b.category_id = ?)
             group by u.product_id
             order by upvotes desc, min(u.created_at) asc
             limit '.max(1, min($limit, 10)),
            [Jakarta::today(), $categoryId, $categoryId],
        ), 'upvotes');
    }

    /**
     * Ramai Hari Ini: check-in unik sah per stan hari ini.
     *
     * @return list<object{business_id: string, checkins: int}>
     */
    public static function crowdedToday(ConnectionInterface $db, int $limit = 20): array
    {
        return self::ints($db->select(
            'select c.business_id, count(*) as checkins
             from checkins c join businesses b on b.id = c.business_id
             where c.checkin_on = ? and c.voided_at is null and b.is_hidden = 0
             group by c.business_id
             order by checkins desc, min(c.created_at) asc
             limit '.max(1, min($limit, 100)),
            [Jakarta::today()],
        ), 'checkins');
    }

    /**
     * Total upvote sepanjang acara per produk.
     *
     * @param  list<string>  $productIds
     * @return array<string, int> product_id => jumlah
     */
    public static function productUpvoteCounts(ConnectionInterface $db, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $rows = $db->select(
            'select product_id, count(*) as upvotes from upvotes
             where product_id in ('.implode(',', array_fill(0, count($productIds), '?')).')
             group by product_id',
            array_values($productIds),
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row->product_id] = (int) $row->upvotes;
        }

        return $counts;
    }

    /**
     * Jumlah upvote HARI INI (WIB) per produk: angka yang dilihat pengunjung.
     * Total sepanjang acara (productUpvoteCounts) hanya untuk penjual.
     *
     * @param  list<string>  $productIds
     * @return array<string, int> product_id => jumlah
     */
    public static function productUpvoteCountsToday(ConnectionInterface $db, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $rows = $db->select(
            'select product_id, count(*) as upvotes from upvotes
             where upvote_on = ? and product_id in ('.implode(',', array_fill(0, count($productIds), '?')).')
             group by product_id',
            [Jakarta::today(), ...array_values($productIds)],
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row->product_id] = (int) $row->upvotes;
        }

        return $counts;
    }

    /**
     * Hasil polling: jumlah suara per opsi, urut posisi.
     *
     * @return list<object{option_id: string, votes: int}>
     */
    public static function pollResults(ConnectionInterface $db, string $postId): array
    {
        return self::ints($db->select(
            'select o.id as option_id, count(v.user_id) as votes
             from poll_options o left join poll_votes v on v.option_id = o.id
             where o.post_id = ?
             group by o.id, o.position
             order by o.position',
            [$postId],
        ), 'votes');
    }

    /**
     * Statistik ringkas bisnis milik penjual yang sedang login (bukan parameter).
     *
     * @return array{checkins_today: int, checkins_total: int, upvotes_today: int, upvotes_total: int}
     */
    public static function myBusiness(ConnectionInterface $db): array
    {
        $biz = AppDb::businessId();
        if ($biz === null) {
            return ['checkins_today' => 0, 'checkins_total' => 0, 'upvotes_today' => 0, 'upvotes_total' => 0];
        }
        $row = $db->selectOne(
            'select
                (select count(*) from checkins c where c.business_id = ? and c.voided_at is null and c.checkin_on = ?) as checkins_today,
                (select count(*) from checkins c where c.business_id = ? and c.voided_at is null) as checkins_total,
                (select count(*) from upvotes u join products p on p.id = u.product_id
                    where p.business_id = ? and u.created_at >= ?) as upvotes_today,
                (select count(*) from upvotes u join products p on p.id = u.product_id
                    where p.business_id = ?) as upvotes_total',
            [$biz, Jakarta::today(), $biz, $biz, Jakarta::todayStartUtc(), $biz],
        );

        return [
            'checkins_today' => (int) $row->checkins_today,
            'checkins_total' => (int) $row->checkins_total,
            'upvotes_today' => (int) $row->upvotes_today,
            'upvotes_total' => (int) $row->upvotes_total,
        ];
    }

    /** Deret metrik dashboard penjual (urutan = urutan di grafik). */
    public const SERIES = ['views', 'upvotes', 'wishlist', 'claims', 'checkins'];

    /**
     * Angka bisnis milik penjual yang sedang login dalam rentang tanggal WIB (inklusif).
     * $from null = sejak awal. Untuk tab periode di dashboard penjual.
     *
     * @return array{views: int, upvotes: int, wishlist: int, claims: int, checkins: int, revenue: int, sales: int}
     */
    public static function myRange(ConnectionInterface $db, ?string $from, string $to): array
    {
        $biz = AppDb::businessId();
        if ($biz === null) {
            return ['views' => 0, 'upvotes' => 0, 'wishlist' => 0, 'claims' => 0, 'checkins' => 0, 'revenue' => 0, 'sales' => 0];
        }
        [$start, $end, $fromDate] = self::bounds($from, $to);
        $row = $db->selectOne(
            'select
                (select count(*) from profile_views v
                    where v.business_id = ? and v.viewed_on between ? and ?) as views,
                (select count(*) from upvotes u join products p on p.id = u.product_id
                    where p.business_id = ? and u.created_at >= ? and u.created_at < ?) as upvotes,
                (select count(*) from wishlist_items w join products p on p.id = w.product_id
                    where p.business_id = ? and w.created_at >= ? and w.created_at < ?) as wishlist,
                (select count(*) from voucher_claims c join vouchers v on v.id = c.voucher_id
                    where v.business_id = ? and c.claimed_at >= ? and c.claimed_at < ?) as claims,
                (select count(*) from checkins c
                    where c.business_id = ? and c.voided_at is null and c.checkin_on between ? and ?) as checkins,
                (select coalesce(sum(s.total), 0) from sales s
                    where s.business_id = ? and s.cancelled_at is null and s.sold_on between ? and ?) as revenue,
                (select count(*) from sales s
                    where s.business_id = ? and s.cancelled_at is null and s.sold_on between ? and ?) as sales',
            [$biz, $fromDate, $to, $biz, $start, $end, $biz, $start, $end, $biz, $start, $end,
                $biz, $fromDate, $to, $biz, $fromDate, $to, $biz, $fromDate, $to],
        );

        return array_map('intval', (array) $row);
    }

    /**
     * Aktivitas bisnis sendiri per jam (WIB, 0-23) atau per tanggal (Y-m-d) untuk grafik batang.
     *
     * @return array<string, array<string, int>> kunci slot => [deret => jumlah]
     */
    public static function myActivity(ConnectionInterface $db, ?string $from, string $to, bool $hourly): array
    {
        $biz = AppDb::businessId();
        if ($biz === null) {
            return [];
        }
        [$start, $end] = self::bounds($from, $to);
        // WIB = UTC+7 tanpa jam musim panas, jadi cukup digeser 7 jam (tanpa tabel zona waktu MySQL).
        $slot = fn (string $col) => $hourly
            ? "hour(date_add({$col}, interval 7 hour))"
            : "date_format(date_add({$col}, interval 7 hour), '%Y-%m-%d')";
        $queries = [
            'views' => 'select '.$slot('v.created_at').' as k, count(*) as n from profile_views v
                where v.business_id = ? and v.created_at >= ? and v.created_at < ? group by k',
            'upvotes' => 'select '.$slot('u.created_at').' as k, count(*) as n from upvotes u join products p on p.id = u.product_id
                where p.business_id = ? and u.created_at >= ? and u.created_at < ? group by k',
            'wishlist' => 'select '.$slot('w.created_at').' as k, count(*) as n from wishlist_items w join products p on p.id = w.product_id
                where p.business_id = ? and w.created_at >= ? and w.created_at < ? group by k',
            'claims' => 'select '.$slot('c.claimed_at').' as k, count(*) as n from voucher_claims c join vouchers v on v.id = c.voucher_id
                where v.business_id = ? and c.claimed_at >= ? and c.claimed_at < ? group by k',
            'checkins' => 'select '.$slot('c.created_at').' as k, count(*) as n from checkins c
                where c.business_id = ? and c.voided_at is null and c.created_at >= ? and c.created_at < ? group by k',
        ];
        $out = [];
        foreach ($queries as $series => $sql) {
            foreach ($db->select($sql, [$biz, $start, $end]) as $row) {
                $out[(string) $row->k][$series] = (int) $row->n;
            }
        }

        return $out;
    }

    /**
     * Kunjungan profil lewat tautan (per asal) dan jumlah tombol Bagikan dipakai, untuk bisnis sendiri.
     *
     * @return array{visits: array<string, int>, shares: int}
     */
    public static function myShares(ConnectionInterface $db, ?string $from, string $to): array
    {
        $biz = AppDb::businessId();
        if ($biz === null) {
            return ['visits' => [], 'shares' => 0];
        }
        $fromDate = $from ?? '1970-01-01';
        $visits = [];
        foreach ($db->select(
            'select source, count(*) as n from profile_views
             where business_id = ? and source is not null and viewed_on between ? and ? group by source',
            [$biz, $fromDate, $to],
        ) as $row) {
            $visits[$row->source] = (int) $row->n;
        }
        $shares = (int) $db->selectOne(
            'select count(*) as n from share_events where business_id = ? and shared_on between ? and ?',
            [$biz, $fromDate, $to],
        )->n;

        return ['visits' => $visits, 'shares' => $shares];
    }

    /**
     * Polling terbaru milik bisnis sendiri (yang tidak disembunyikan panitia) beserta hasilnya.
     *
     * @return array{question: string, total: int, options: list<array{label: string, votes: int}>}|null
     */
    public static function myLatestPoll(ConnectionInterface $db): ?array
    {
        $biz = AppDb::businessId();
        if ($biz === null) {
            return null;
        }
        $post = $db->selectOne(
            'select id, poll_question from posts
             where business_id = ? and poll_question is not null and hidden_at is null and deleted_at is null
             order by created_at desc limit 1',
            [$biz],
        );
        if ($post === null) {
            return null;
        }
        $options = array_map(fn ($r) => ['label' => $r->label, 'votes' => (int) $r->votes], $db->select(
            'select o.label, count(v.user_id) as votes
             from poll_options o left join poll_votes v on v.option_id = o.id
             where o.post_id = ? group by o.id, o.label, o.position order by o.position',
            [$post->id],
        ));

        return [
            'question' => $post->poll_question,
            'total' => array_sum(array_column($options, 'votes')),
            'options' => $options,
        ];
    }

    /**
     * Batas rentang: [awal UTC, akhir UTC (eksklusif), tanggal awal WIB].
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private static function bounds(?string $from, string $to): array
    {
        return [
            $from === null ? '1970-01-01 00:00:00' : Jakarta::dayStartUtc($from),
            Jakarta::dayStartUtc(CarbonImmutable::parse($to)->addDay()->toDateString()),
            $from ?? '1970-01-01',
        ];
    }

    /**
     * Upvote hari ini per produk milik bisnis sendiri.
     *
     * @return array<string, int> product_id => jumlah
     */
    public static function myProductUpvotesToday(ConnectionInterface $db): array
    {
        $biz = AppDb::businessId();
        if ($biz === null) {
            return [];
        }
        $counts = [];
        foreach ($db->select(
            'select u.product_id, count(*) as upvotes from upvotes u join products p on p.id = u.product_id
             where p.business_id = ? and u.created_at >= ? group by u.product_id',
            [$biz, Jakarta::todayStartUtc()],
        ) as $row) {
            $counts[$row->product_id] = (int) $row->upvotes;
        }

        return $counts;
    }

    /**
     * @param  list<object>  $rows
     * @return list<object>
     */
    private static function ints(array $rows, string $column): array
    {
        foreach ($rows as $row) {
            $row->{$column} = (int) $row->{$column};
        }

        return $rows;
    }
}
