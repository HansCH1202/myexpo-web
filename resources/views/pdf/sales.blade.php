<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Riwayat transaksi {{ $business->name }}</title>
<style>
  @page { margin: 28px 32px; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #18181b; }
  h1 { font-size: 18px; margin: 0 0 2px; }
  .meta { color: #6b6b74; margin: 0 0 18px; }
  h2 { font-size: 13px; margin: 18px 0 6px; }
  table { width: 100%; border-collapse: collapse; }
  th { text-align: left; font-weight: bold; color: #6b6b74; border-bottom: 1px solid #d4d4d8; padding: 6px 4px; }
  td { border-bottom: 1px solid #ececef; padding: 6px 4px; vertical-align: top; }
  .num { text-align: right; white-space: nowrap; }
  .time { width: 52px; white-space: nowrap; }
  tfoot td { font-weight: bold; border-bottom: 0; border-top: 1px solid #d4d4d8; }
  .grand { margin-top: 22px; font-size: 13px; font-weight: bold; text-align: right; }
  .empty { color: #6b6b74; }

  /* Watermark logo MyExpo di tengah setiap halaman (position: fixed = diulang tiap halaman). */
  .wm {
    position: fixed;
    top: 300px;
    left: 0;
    right: 0;
    text-align: center;
    transform: rotate(-30deg);
    opacity: 0.07;
    z-index: -1;
  }
  .wm-mark {
    display: inline-block;
    width: 122px;
    height: 122px;
    line-height: 122px;
    border-radius: 34px;
    /* Di watermark transparan, kotak hitam + M putih tidak terbaca: pakai bingkai + M gelap. */
    border: 14px solid #18181b;
    color: #18181b;
    font-size: 96px;
    font-weight: bold;
    vertical-align: middle;
  }
  .wm-name {
    display: inline-block;
    margin-left: 24px;
    font-size: 110px;
    font-weight: bold;
    color: #18181b;
    vertical-align: middle;
  }
  .wm-small {
    position: fixed;
    left: 0;
    right: 0;
    font-size: 15px;
    font-weight: bold;
    color: #18181b;
    opacity: 0.05;
    text-align: center;
    letter-spacing: 6px;
    z-index: -1;
  }
</style>
</head>
<body>
  <div class="wm"><span class="wm-mark">M</span><span class="wm-name">MyExpo</span></div>
  @foreach ([60, 200, 620, 760, 900] as $y)
    <div class="wm-small" style="top: {{ $y }}px;">MYEXPO · MYEXPO · MYEXPO · MYEXPO</div>
  @endforeach
  <h1>Riwayat transaksi — {{ $business->name }}</h1>
  <p class="meta">Stan {{ $business->stand_code ?? '-' }} · Dicetak {{ $printedAt }} WIB · Transaksi yang dibatalkan tidak ikut.</p>

  @forelse ($days as $day)
    <h2>{{ $day['label'] }}</h2>
    <table>
      <thead>
        <tr><th class="time">Waktu</th><th>Yang dibeli</th><th class="num">Harga</th></tr>
      </thead>
      <tbody>
        @foreach ($day['sales'] as $sale)
          <tr>
            <td class="time">{{ $sale['time'] }}</td>
            <td>{{ $sale['items'] }}</td>
            <td class="num">Rp{{ number_format($sale['total'], 0, ',', '.') }}</td>
          </tr>
        @endforeach
      </tbody>
      <tfoot>
        <tr>
          <td colspan="2">Total {{ count($day['sales']) }} transaksi</td>
          <td class="num">Rp{{ number_format($day['total'], 0, ',', '.') }}</td>
        </tr>
      </tfoot>
    </table>
  @empty
    <p class="empty">Belum ada transaksi.</p>
  @endforelse

  @if (count($days) > 1)
    <p class="grand">Total semua hari: Rp{{ number_format($grandTotal, 0, ',', '.') }}</p>
  @endif
</body>
</html>
