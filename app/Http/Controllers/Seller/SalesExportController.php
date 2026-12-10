<?php

namespace App\Http\Controllers\Seller;

use App\Support\AppDb;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Ekspor riwayat transaksi kasir ke PDF, dipisah per hari jualan (1 stan berjualan
 * 2 hari dalam 1 batch). Hanya transaksi aktif (yang dibatalkan tidak ikut) dan
 * hanya milik bisnis penjual sendiri (`business_id = @app_biz`).
 */
class SalesExportController extends SellerController
{
    public function __invoke(Request $request): Response
    {
        [$business, $days] = AppDb::asUser($this->seller($request), fn ($db) => [
            $db->selectOne('select name, stand_code from businesses where id = @app_biz'),
            self::days($db),
        ]);

        $pdf = Pdf::loadView('pdf.sales', [
            'business' => $business,
            'days' => $days,
            'grandTotal' => array_sum(array_column($days, 'total')),
            'printedAt' => CarbonImmutable::now('Asia/Jakarta')->locale('id')->translatedFormat('j F Y, H.i'),
        ])->setPaper('a4');

        return $pdf->download('transaksi-'.Str::slug($business->name).'.pdf');
    }

    /**
     * Transaksi aktif milik bisnis sendiri, dikelompokkan per tanggal jualan (WIB), urut waktu.
     *
     * @return list<array{date: string, label: string, sales: list<array{time: string, items: string, total: int}>, total: int}>
     */
    public static function days(ConnectionInterface $db): array
    {
        $sales = $db->select(
            'select id, sold_on, created_at, total from sales
             where business_id = @app_biz and cancelled_at is null
             order by sold_on, created_at',
        );

        $items = [];
        foreach ($db->select(
            'select i.sale_id, i.product_name, i.quantity from sale_items i
             join sales s on s.id = i.sale_id
             where s.business_id = @app_biz and s.cancelled_at is null
             order by i.id',
        ) as $i) {
            $items[$i->sale_id][] = ((int) $i->quantity).'× '.$i->product_name;
        }

        $days = [];
        foreach ($sales as $sale) {
            $date = (string) $sale->sold_on;
            $days[$date] ??= ['date' => $date, 'sales' => [], 'total' => 0];
            $days[$date]['sales'][] = [
                'time' => CarbonImmutable::parse($sale->created_at, 'UTC')->setTimezone('Asia/Jakarta')->format('H.i'),
                'items' => implode(', ', $items[$sale->id] ?? []),
                'total' => (int) $sale->total,
            ];
            $days[$date]['total'] += (int) $sale->total;
        }

        // "Hari ke-N" = hari acara ke-N (sama dengan tab di Kasir/Dashboard), bukan urutan di PDF:
        // stan Batch 2 tertulis Hari ke-3 & 4.
        $start = CarbonImmutable::parse($db->selectOne('select starts_on from events where id = 1')->starts_on);

        return array_map(function (array $day) use ($start) {
            $date = CarbonImmutable::parse($day['date']);
            $n = (int) $start->diffInDays($date, false) + 1;
            $label = $date->locale('id')->translatedFormat('l, j F Y');
            $day['label'] = $n >= 1 ? "Hari ke-{$n} — {$label}" : $label;

            return $day;
        }, array_values($days));
    }
}
