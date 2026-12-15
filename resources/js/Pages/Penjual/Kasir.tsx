import { Head, router, usePage } from "@inertiajs/react";
import { useState } from "react";
import { EmptyCard } from "@/components/product/EmptyCard";
import { ProductVisual } from "@/components/product/ProductVisual";
import { cx, Pill, Tabs, ui } from "@/components/ui/Controls";
import { Field, form, parseRupiah } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import { Sheet, sheetFooter } from "@/components/ui/Sheet";
import { useToast } from "@/components/ui/Toast";
import { formatRupiah } from "@/lib/format";
import { formatDate, formatTime, jakartaDate } from "@/lib/time";
import type { DiscountType, PaymentMethod, VoucherKind } from "@/lib/types";
import { computeDiscount } from "@/lib/voucher-rules";
import { SellerHeader } from "./parts/SellerHeader";
import type { SellerPageProps } from "./parts/types";
import { firstError } from "./parts/upload";
import sl from "./parts/seller.module.css";
import styles from "./parts/kasir.module.css";

type CartLine = { productId: string; quantity: number };
type CashierProduct = {
  id: string;
  name: string;
  price: number;
  isAvailable: boolean;
  imageUrl: string | null;
};
type SaleRow = {
  id: string;
  /** Tanggal jualan (WIB, YYYY-MM-DD). */
  soldOn: string;
  paymentMethod: PaymentMethod;
  subtotal: number;
  discount: number;
  total: number;
  createdAt: string;
  cancelledAt: string | null;
  cancelReason: string | null;
  cancelKind: "cancel" | "edit" | null;
  hasVoucher: boolean;
  /** Potongan dari paket bundling (harga paket ditetapkan penjual), bukan voucher. */
  isBundle: boolean;
  /** Rekap: dicatat di hari setelah tanggal jualannya. */
  isRecap: boolean;
  /** Dicatat hari ini (rekap yang dicatat hari ini masih boleh dibatalkan). */
  recordedToday: boolean;
  codes: string | null;
  items: { productName: string; quantity: number; unitPrice: number }[];
};
/** Hasil cek kode dari server (lookup_voucher). Hanya untuk tampilan; potongan final dihitung record_sale. */
type VoucherPreview = {
  code: string;
  voucher: {
    title: string;
    kind: VoucherKind;
    discountType: DiscountType;
    discountValue: number;
    minPurchase: number;
    maxDiscount: number | null;
  };
};
type Props = {
  products: CashierProduct[];
  /** Semua transaksi milik sendiri, semua hari jualan. */
  sales: SaleRow[];
  /** Hari ini (WIB, YYYY-MM-DD). */
  today: string;
  /** Tanggal jualan stan ini sesuai batch (WIB, YYYY-MM-DD). */
  sellingDays: string[];
  live: boolean;
  /** Kasir bisa mencatat hari ini: hari acara dan batch stan ini sedang berjualan (dicek ulang di server). */
  openToday: boolean;
  startsOn: string;
};

/**
 * Kode voucher berformat "MX-XXXXXX". Penjual cukup mengetik huruf/angkanya saja;
 * tanda "-" ditambahkan otomatis setelah 2 karakter pertama.
 */
function formatVoucherCode(raw: string): string {
  const chars = raw
    .toUpperCase()
    .replace(/[^A-Z0-9]/g, "")
    .slice(0, 8);
  return chars.length > 2 ? `${chars.slice(0, 2)}-${chars.slice(2)}` : chars;
}

function xsrf(): string {
  const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
  return m ? decodeURIComponent(m[1]) : "";
}

/**
 * Pilihan metode bayar sudah tidak ditampilkan; server masih mewajibkan isian ini,
 * jadi setiap transaksi dicatat dengan nilai bawaan "cash".
 */
const DEFAULT_METHOD: PaymentMethod = "cash";

export default function Kasir({
  products,
  sales: allSales,
  today,
  sellingDays,
  live,
  openToday,
  startsOn,
}: Props) {
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const color = usePage<SellerPageProps>().props.sellerBusiness?.color ?? "blue";

  const [cart, setCart] = useState<CartLine[]>([]);
  const [useVoucher, setUseVoucher] = useState(false);
  const [code, setCode] = useState("");
  // Voucher yang sudah dicek & dipasang (maks. 2: 1 stan + 1 panitia).
  const [applied, setApplied] = useState<VoucherPreview[]>([]);
  const [rejected, setRejected] = useState<{
    title: string | null;
    reason: string;
  } | null>(null);
  const [cancelling, setCancelling] = useState<SaleRow | null>(null);
  // Paket bundling: penjual menetapkan sendiri harga total isi keranjang (tidak bisa digabung voucher).
  const [useBundle, setUseBundle] = useState(false);
  const [bundlePrice, setBundlePrice] = useState("");

  const lines = cart
    .map((l) => ({
      ...l,
      product: products.find((p) => p.id === l.productId),
    }))
    .filter((l) => l.product);
  const subtotal = lines.reduce((n, l) => n + l.product!.price * l.quantity, 0);
  const own = applied.find((p) => p.voucher.kind === "business");
  const badge = applied.find((p) => p.voucher.kind === "badge");
  const voucherOk = useVoucher && applied.length > 0;
  const belowMin = useVoucher ? applied.find((p) => subtotal < p.voucher.minPurchase) : undefined;
  // Potongan stan dulu, lalu voucher panitia dari sisa (sama dengan record_sale).
  const ownDiscount = useVoucher && own && !belowMin ? computeDiscount(own.voucher, subtotal) : 0;
  const badgeDiscount =
    useVoucher && badge && !belowMin
      ? Math.min(badge.voucher.discountValue, subtotal - ownDiscount)
      : 0;
  const itemCount = lines.reduce((n, l) => n + l.quantity, 0);
  const bundleValue = useBundle ? parseRupiah(bundlePrice) : 0;
  // Sama dengan Cashier::record: min. 2 barang, harga paket 1 .. (harga normal - 1).
  const bundleProblem = !useBundle
    ? null
    : itemCount < 2
      ? "Paket minimal berisi 2 barang."
      : bundleValue >= subtotal
        ? `Harga paket harus lebih murah dari harga normal (${formatRupiah(subtotal)}).`
        : null;
  const bundleDiscount = useBundle && bundleValue > 0 && !bundleProblem ? subtotal - bundleValue : 0;
  const discount = ownDiscount + badgeDiscount + bundleDiscount;
  const total = subtotal - discount;

  const add = (productId: string, delta = 1) =>
    setCart((c) => {
      const found = c.find((l) => l.productId === productId);
      if (!found) return delta > 0 ? [...c, { productId, quantity: delta }] : c;
      return c
        .map((l) =>
          l.productId === productId ? { ...l, quantity: Math.min(l.quantity + delta, 999) } : l,
        )
        .filter((l) => l.quantity > 0);
    });

  const resetForm = () => {
    setCart([]);
    setUseBundle(false);
    setBundlePrice("");
    setUseVoucher(false);
    setCode("");
    setApplied([]);
    setRejected(null);
  };

  const check = async (value = code) => {
    let data: {
      code: string;
      usable: boolean;
      reason: string | null;
      message?: string;
    } & Partial<VoucherPreview["voucher"]>;
    try {
      const res = await fetch("/penjual/kasir/cek", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
          "X-XSRF-TOKEN": xsrf(),
        },
        body: JSON.stringify({ code: value }),
      });
      data = await res.json();
      if (!res.ok) {
        const msg =
          res.status === 429
            ? "Terlalu banyak percobaan. Tunggu 1 menit."
            : (data.message ?? "Kode voucher tidak bisa dicek.");
        return setRejected({ title: null, reason: msg });
      }
    } catch {
      return setRejected({
        title: null,
        reason: "Koneksi bermasalah. Coba lagi.",
      });
    }
    if (!data.usable)
      return setRejected({
        title: null,
        reason: data.reason ?? "Voucher tidak bisa dipakai.",
      });
    const p: VoucherPreview = {
      code: data.code,
      voucher: {
        title: data.title ?? data.code,
        kind: data.kind!,
        discountType: data.discountType!,
        discountValue: data.discountValue ?? 0,
        minPurchase: data.minPurchase ?? 0,
        maxDiscount: data.maxDiscount ?? null,
      },
    };
    if (applied.some((a) => a.code === p.code))
      return setRejected({
        title: p.voucher.title,
        reason: "Kode ini sudah dipasang.",
      });
    if (applied.some((a) => a.voucher.kind === p.voucher.kind))
      return setRejected({
        title: p.voucher.title,
        reason:
          p.voucher.kind === "business"
            ? "Sudah ada voucher stan di transaksi ini. Pisahkan jadi 2 transaksi."
            : "Sudah ada voucher panitia di transaksi ini.",
      });
    setApplied((a) => [...a, p]);
    setRejected(null);
    setCode("");
  };

  // Hanya id produk, jumlah, metode, dan kode voucher yang dikirim. Harga & potongan dihitung server.
  const save = () => {
    router.post(
      "/penjual/kasir",
      {
        items: cart.map((l) => ({
          product_id: l.productId,
          quantity: l.quantity,
        })),
        payment_method: DEFAULT_METHOD,
        voucher_codes: useVoucher ? applied.map((a) => a.code) : [],
        bundle_price: useBundle ? bundleValue : null,
        // Tab hari jualan yang sudah lewat = rekap untuk tanggal itu (dicek ulang di server).
        sold_on: isRecap ? shownDay : null,
      },
      {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onSuccess: (page) => {
          if (!(page.props as { notice?: { error?: string | null } }).notice?.error) resetForm();
        },
        onError: (errors) => toast(firstError(errors) ?? "Transaksi belum tersimpan."),
      },
    );
  };

  // Tab per hari jualan sesuai batch stan (1 stan berjualan 2 hari per batch), ditambah hari
  // lain yang kebetulan punya transaksi. Hari ini ikut bila kasir buka hari ini.
  const saleDays = [...new Set([...sellingDays, ...allSales.map((x) => x.soldOn), ...(openToday ? [today] : [])])].sort();
  // Bukan hari jualan (mis. setelah acara): buka tab hari jualan terakhir yang sudah lewat.
  const defaultDay = openToday ? today : ([...saleDays].reverse().find((d) => d <= today) ?? saleDays[0] ?? today);
  const [day, setDay] = useState(defaultDay);
  const shownDay = saleDays.includes(day) ? day : defaultDay;
  const isToday = shownDay === today;
  // Rekap: selama acara, tab hari jualan stan ini yang sudah lewat bisa diisi transaksi yang terlewat.
  const isRecap = live && shownDay < today && sellingDays.includes(shownDay);
  // Mencatat transaksi di tab hari ini saat kasir buka (hari jualan batch stan ini), atau rekap.
  const canRecord = (isToday && openToday) || isRecap;
  const firstSellingDay = sellingDays[0] ?? startsOn.slice(0, 10);
  const sales = allSales.filter((x) => x.soldOn === shownDay);
  // "Hari N" = hari acara ke-N (sama dengan tab di Dashboard).
  const dayLabel = (d: string) =>
    `Hari ${Math.round((Date.parse(`${d}T00:00:00Z`) - Date.parse(`${startsOn.slice(0, 10)}T00:00:00Z`)) / 86_400_000) + 1}`;
  const active = sales.filter((x) => !x.cancelledAt);
  const revenue = active.reduce((n, x) => n + x.total, 0);
  const cancelled = sales.filter((x) => x.cancelledAt);
  const renderSale = (sale: (typeof sales)[number]) => {
    return (
      <li key={sale.id} className={cx(sale.cancelledAt && styles.cancelled)}>
        <div className={styles.saleTop}>
          <b className="num">{formatRupiah(sale.total)}</b>
          <span className={styles.saleRight}>
            {sale.isRecap ? (
              <span className={styles.recap} title={`Transaksi ${dayLabel(sale.soldOn)}, dicatat ${dayLabel(jakartaDate(new Date(sale.createdAt)))}`}>
                Rekap · dicatat {dayLabel(jakartaDate(new Date(sale.createdAt)))}
              </span>
            ) : null}
            <span className="num">{formatTime(sale.createdAt)}</span>
            {/* Batal hanya untuk transaksi hari ini (termasuk rekap yang dicatat hari ini). */}
            {sale.cancelledAt ? null : (
              <button
                type="button"
                className={cx(ui.btn, ui.sm)}
                disabled={sale.soldOn !== today && !sale.recordedToday}
                title={sale.soldOn !== today && !sale.recordedToday ? "Riwayat hari lain hanya bisa dilihat" : undefined}
                onClick={() => setCancelling(sale)}
              >
                Batalkan
              </button>
            )}
          </span>
        </div>
        <small>
          {sale.items.map((i) => `${i.quantity}× ${i.productName}`).join(", ")}
          {sale.discount > 0 ? (
            <>
              <i className={styles.saleSep} aria-hidden="true" />
              {sale.isBundle ? "paket" : `voucher ${sale.codes ?? ""}`} (−
              {formatRupiah(sale.discount)})
            </>
          ) : null}
        </small>
        {sale.cancelledAt && sale.cancelReason ? (
          <p className={styles.reasonBox}>
            {sale.cancelKind === "edit" ? "Diubah" : "Alasan"}: {sale.cancelReason}
          </p>
        ) : null}
      </li>
    );
  };

  // Halaman kasir tampil sejak hari jualan pertama stan ini, dan tetap tampil setelah acara
  // (riwayat & Export PDF). Sebelumnya: kartu kosong.
  if (!openToday && !allSales.length && today < firstSellingDay) {
    return (
      <>
        <Head title="Kasir" />
        <SellerHeader title="Kasir" showPhase={false} />
        <section className={sl.board}>
          {/* Empty state standar (sama dengan kartu kosong lain). */}
          <EmptyCard
            art="standSoon"
            title="Kasir dibuka di hari jualan stanmu"
            primary={{
              label: "Siapkan produk",
              icon: "box",
              href: "/penjual/produk",
            }}
          >
            Pencatatan penjualan dan penebusan voucher dimulai {formatDate(firstSellingDay)}. Sementara
            itu, siapkan katalog dan harga di menu Produk.
          </EmptyCard>
        </section>
      </>
    );
  }

  return (
    <>
      <Head title="Kasir" />
      <section className={sl.board}>
        {/* Judul halaman, tombol Export di kanan. */}
        <div className={sl.bar}>
          <h1 className={sl.boardTitle}>Kasir</h1>
          <div className={sl.barR}>
            {/* Unduh riwayat transaksi (semua hari jualan, dipisah per hari) sebagai PDF. */}
            <a
              href="/penjual/kasir/export"
              className={cx(ui.btn, ui.solid, styles.exportBtn)}
              download
            >
              Export PDF
            </a>
          </div>
        </div>
        <div className={styles.layout}>
          <section aria-label="Katalog" className={cx(sl.card, sl.pad, styles.areaCatalog)}>
            <div className={sl.cardH}>
              <h2>Katalog</h2>
              {products.length && canRecord ? <span className={ui.note}>Ketuk produk untuk menambah</span> : null}
            </div>
            {products.length ? null : (
              <EmptyCard
                compact
                art="store"
                title="Belum ada produk"
                primary={{ label: "Tambah produk", icon: "box", href: "/penjual/produk" }}
              >
                Kasir memakai harga dari katalog. Tambahkan produk dulu di menu Produk.
              </EmptyCard>
            )}
            <div className={styles.catalog}>
              {products.map((p) => {
                const qty = cart.find((l) => l.productId === p.id)?.quantity ?? 0;
                return (
                  <button
                    key={p.id}
                    type="button"
                    className={cx(styles.tile, qty > 0 && styles.tileOn)}
                    // Tab hari lain hanya untuk melihat riwayat: katalog tidak bisa dipakai.
                    disabled={!p.isAvailable || !canRecord}
                    title={
                      !canRecord ? "Hanya melihat riwayat" : p.isAvailable ? undefined : "Stok habis"
                    }
                    onClick={() => add(p.id)}
                  >
                    <span className={styles.tileImg}>
                      <ProductVisual name={p.name} color={color} size="sm" src={p.imageUrl} />
                    </span>
                    <span className={styles.tileText}>
                      <b>{p.name}</b>
                      <span className="num">{formatRupiah(p.price)}</span>
                    </span>
                    {qty > 0 ? <span className={`${styles.badge} num`}>{qty}</span> : null}
                  </button>
                );
              })}
            </div>
          </section>

          <section id="kasir-keranjang" className={cx(sl.card, sl.pad, styles.areaCart)} aria-label="Keranjang">
            {canRecord ? (
              <>
                {isRecap ? (
                  <p className={styles.recapNote}>
                    <b>Mode rekap {dayLabel(shownDay)}.</b> Transaksi yang lupa dicatat masuk ke {dayLabel(shownDay)} dan diberi
                    label Rekap.
                  </p>
                ) : null}
                <div className={sl.cardH}>
                  <h2>Keranjang</h2>
                  {cart.length ? (
                    <button type="button" className={ui.link} onClick={() => setCart([])}>
                      Kosongkan
                    </button>
                  ) : null}
                </div>
                {lines.length ? (
                  <ul className={styles.lines}>
                    {lines.map((l) => (
                      <li key={l.productId}>
                        <span className={styles.lineName}>
                          <b>{l.product!.name}</b>
                          <small className="num">{formatRupiah(l.product!.price)}</small>
                        </span>
                        <span className={styles.stepper}>
                          <button
                            type="button"
                            aria-label={`Kurangi ${l.product!.name}`}
                            onClick={() => add(l.productId, -1)}
                          >
                            −
                          </button>
                          <span className="num" aria-live="polite">
                            {l.quantity}
                          </span>
                          <button
                            type="button"
                            aria-label={`Tambah ${l.product!.name}`}
                            onClick={() => add(l.productId, 1)}
                          >
                            +
                          </button>
                        </span>
                        <b className={`${styles.lineTotal} num`}>
                          {formatRupiah(l.product!.price * l.quantity)}
                        </b>
                      </li>
                    ))}
                  </ul>
                ) : (
                  <EmptyCard compact art="store" title="Keranjang masih kosong">
                    Ketuk produk di katalog untuk menambahkannya ke keranjang.
                  </EmptyCard>
                )}

                <label className={cx(form.check, styles.voucherCheck)}>
                  <input
                    type="checkbox"
                    checked={useBundle}
                    onChange={(e) => {
                      setUseBundle(e.target.checked);
                      if (e.target.checked) {
                        setUseVoucher(false);
                        setApplied([]);
                        setRejected(null);
                      }
                    }}
                  />
                  Paket bundling
                </label>

                {useBundle ? (
                  <div className={styles.voucher}>
                    <label className="visually-hidden" htmlFor="bundle-price">
                      Harga paket (Rp)
                    </label>
                    <input
                      id="bundle-price"
                      className={cx(form.input, form.body)}
                      inputMode="numeric"
                      value={bundlePrice ? formatRupiah(parseRupiah(bundlePrice)) : ""}
                      placeholder="Harga paket, mis. Rp25.000"
                      autoComplete="off"
                      onChange={(e) => setBundlePrice(e.target.value.replace(/[^\d]/g, "").slice(0, 9))}
                    />
                    {bundleValue > 0 && bundleProblem ? <small className={styles.warn}>{bundleProblem}</small> : null}
                  </div>
                ) : null}

                <label className={cx(form.check, styles.voucherCheck)}>
                  <input
                    type="checkbox"
                    checked={useVoucher}
                    onChange={(e) => {
                      setUseVoucher(e.target.checked);
                      if (e.target.checked) setUseBundle(false);
                      if (!e.target.checked) {
                        setApplied([]);
                        setRejected(null);
                      }
                    }}
                  />
                  Pembeli pakai voucher
                </label>

                {useVoucher ? (
                  <div className={styles.voucher}>
                    {applied.length ? (
                      <ul className={styles.applied}>
                        {applied.map((a) => (
                          <li key={a.code}>
                            <Icon name="ticket" size={15} />
                            <b>{a.voucher.title}</b>
                            {a.voucher.kind === "badge" ? (
                              <Pill color="purple">Panitia</Pill>
                            ) : null}
                            <button
                              type="button"
                              className={styles.remove}
                              aria-label={`Lepas ${a.voucher.title}`}
                              onClick={() => setApplied((x) => x.filter((y) => y.code !== a.code))}
                            >
                              <Icon name="x" size={14} />
                            </button>
                          </li>
                        ))}
                      </ul>
                    ) : null}
                    {/* Satu transaksi hanya satu voucher: kolom kode hilang setelah voucher dipasang. */}
                    {applied.length === 0 ? (
                      <div className={styles.codeRow}>
                        <label className="visually-hidden" htmlFor="voucher-code">
                          Kode voucher
                        </label>
                        <input
                          id="voucher-code"
                          className={cx(form.input, form.body)}
                          value={code}
                          placeholder="MX-XXXXXX"
                          autoCapitalize="characters"
                          autoComplete="off"
                          maxLength={9}
                          onChange={(e) => {
                            setCode(formatVoucherCode(e.target.value));
                            setRejected(null);
                          }}
                          onKeyDown={(e) => {
                            if (e.key === "Enter") {
                              e.preventDefault();
                              check();
                            }
                          }}
                        />
                        <button
                          type="button"
                          className={ui.btn}
                          onClick={() => check()}
                          disabled={!code.trim()}
                        >
                          Cek
                        </button>
                      </div>
                    ) : null}
                    {rejected ? (
                      <div className={cx(styles.preview, styles.previewBad, styles.rejectRow)}>
                        {/* Ikon beda: ikon garis seperti di dropdown kategori — nonaktif (lingkaran dicoret, merah) vs kode salah (lingkaran silang, merah). */}
                        {/dinonaktifkan/i.test(rejected.reason) ? (
                          <span
                            className={cx(styles.rejectIc, styles.rejectOff)}
                            aria-hidden="true"
                          >
                            <Icon name="ban" size={18} />
                          </span>
                        ) : /tidak ditemukan/i.test(rejected.reason) ? (
                          <span
                            className={cx(styles.rejectIc, styles.rejectWrong)}
                            aria-hidden="true"
                          >
                            <Icon name="xCircle" size={18} />
                          </span>
                        ) : null}
                        <span className={styles.rejectText}>
                          {rejected.title ? <b>{rejected.title}</b> : null}
                          <small>{rejected.reason}</small>
                        </span>
                      </div>
                    ) : null}
                    {belowMin ? (
                      <small className={styles.warn}>
                        Minimal belanja {formatRupiah(belowMin.voucher.minPurchase)} untuk{" "}
                        {belowMin.voucher.title}.
                      </small>
                    ) : null}
                  </div>
                ) : null}

                <dl className={styles.sum}>
                  <div>
                    <dt>Subtotal</dt>
                    <dd className="num">{formatRupiah(subtotal)}</dd>
                  </div>
                  {ownDiscount > 0 ? (
                    <div>
                      <dt>Potongan voucher stan</dt>
                      <dd className="num">−{formatRupiah(ownDiscount)}</dd>
                    </div>
                  ) : null}
                  {badgeDiscount > 0 ? (
                    <div>
                      <dt>Potongan voucher panitia</dt>
                      <dd className="num">−{formatRupiah(badgeDiscount)}</dd>
                    </div>
                  ) : null}
                  {bundleDiscount > 0 ? (
                    <div>
                      <dt>Potongan paket</dt>
                      <dd className="num">−{formatRupiah(bundleDiscount)}</dd>
                    </div>
                  ) : null}
                  <div className={styles.total}>
                    <dt>Total</dt>
                    <dd className="num">{formatRupiah(total)}</dd>
                  </div>
                </dl>
                <button
                  type="button"
                  className={cx(ui.btn, ui.solid, ui.block)}
                  disabled={
                    busy ||
                    !cart.length ||
                    (useVoucher && !voucherOk) ||
                    Boolean(belowMin) ||
                    (useBundle && (bundleValue < 1 || Boolean(bundleProblem)))
                  }
                  onClick={save}
                >
                  <Icon name="check" size={16} />
                  Simpan transaksi
                </button>
              </>
            ) : (
              <>
                <div className={sl.cardH}>
                  <h2>Keranjang</h2>
                </div>
                {/* Tab hari lain / bukan hari jualan: hanya melihat riwayat. */}
                <EmptyCard compact art="store" title="Hanya untuk melihat riwayat">
                  {openToday ? (
                    <>
                      Transaksi {dayLabel(shownDay)} tidak bisa diubah atau ditambah. Buka tab{" "}
                      {dayLabel(today)} untuk mencatat transaksi baru.
                    </>
                  ) : today > (sellingDays[sellingDays.length - 1] ?? today) ? (
                    "Hari jualan stanmu sudah selesai. Riwayat dan Export PDF tetap bisa dibuka."
                  ) : (
                    `Hari ini bukan hari jualan stanmu. Kasir mencatat transaksi di ${sellingDays.map(dayLabel).join(" & ")}.`
                  )}
                </EmptyCard>
              </>
            )}
          </section>

          <div className={styles.areaTx}>
            {/* Tab hari jualan tepat di atas kartu transaksi, selebar kartu. */}
            <div className={styles.dayTabs}>
              <Tabs
                label="Riwayat per hari jualan"
                value={shownDay}
                onChange={setDay}
                options={saleDays.map((d) => ({
                  value: d,
                  label: dayLabel(d),
                  // Hari yang belum tiba belum bisa dibuka (sama dengan Dashboard).
                  disabled: d > today,
                  title: d > today ? "Belum dimulai" : undefined,
                }))}
              />
            </div>
            <section
              className={cx(sl.card, sl.pad)}
              aria-label={isToday ? "Transaksi hari ini" : `Transaksi ${dayLabel(shownDay)}`}
            >
              <div className={sl.cardH}>
                <h2>{isToday ? "Transaksi hari ini" : `Transaksi ${dayLabel(shownDay)}`}</h2>
                <span className={cx(sl.count, "num")} title="Jumlah transaksi">
                  {active.length}
                </span>
                <h2 className={cx(styles.txTotal, "num")}>
                  Total transaksi: <b>{formatRupiah(revenue)}</b>
                </h2>
              </div>
              {active.length ? (
                <ul className={styles.sales}>{active.map(renderSale)}</ul>
              ) : (
                <p className={ui.note}>
                  {isToday
                    ? "Belum ada transaksi hari ini."
                    : "Tidak ada transaksi aktif di hari itu."}
                </p>
              )}
              <p className={ui.note}>
                Transaksi tidak pernah dihapus. Bila salah input, batalkan lalu catat ulang
                transaksi yang benar.
              </p>
            </section>
            {cancelled.length ? (
              <section className={cx(sl.card, sl.pad)} aria-label="Transaksi dibatalkan">
                <div className={sl.cardH}>
                  <h2>Transaksi dibatalkan</h2>
                  <span className={cx(sl.count, "num")} title="Jumlah transaksi dibatalkan">
                    {cancelled.length}
                  </span>
                </div>
                <ul className={styles.sales}>{cancelled.map(renderSale)}</ul>
              </section>
            ) : null}
          </div>
        </div>
      </section>

      {/* HP & tablet: keranjang ada di bawah katalog. Bar total menempel di bawah supaya
          penjual bisa menyimpan tanpa menggulir. Desktop (keranjang di samping) tidak memakainya. */}
      {canRecord && cart.length ? (
        <div className={styles.stickyBar} role="region" aria-label="Ringkasan keranjang">
          <a href="#kasir-keranjang" className={styles.stickyInfo}>
            <span>{cart.reduce((n, l) => n + l.quantity, 0)} item</span>
            <b className="num">{formatRupiah(total)}</b>
          </a>
          <button
            type="button"
            className={cx(ui.btn, ui.solid)}
            disabled={busy || (useVoucher && !voucherOk) || Boolean(belowMin) || (useBundle && (bundleValue < 1 || Boolean(bundleProblem)))}
            onClick={save}
          >
            <Icon name="check" size={16} />
            Simpan
          </button>
        </div>
      ) : null}

      <Sheet
        open={cancelling !== null}
        onClose={() => setCancelling(null)}
        title="Batalkan transaksi"
        size="sm"
      >
        {cancelling ? (
          <CancelForm
            key={cancelling.id}
            sale={cancelling}
            onDone={() => setCancelling(null)}
            onError={(m) => toast(m)}
          />
        ) : null}
      </Sheet>
    </>
  );
}

function CancelForm({
  sale,
  onDone,
  onError,
}: {
  sale: SaleRow;
  onDone: () => void;
  onError: (m: string) => void;
}) {
  const [reason, setReason] = useState("");
  const items = sale.items.map((i) => `${i.quantity}× ${i.productName}`).join(", ");
  return (
    <form
      className={form.form}
      onSubmit={(e) => {
        e.preventDefault();
        router.post(
          `/penjual/kasir/${sale.id}/batal`,
          { reason },
          {
            preserveScroll: true,
            onSuccess: (page) => {
              if (
                !(
                  page.props as {
                    notice?: { error?: string | null };
                  }
                ).notice?.error
              )
                onDone();
            },
            onError: (errors) => onError(firstError(errors) ?? "Transaksi belum dibatalkan."),
          },
        );
      }}
    >
      <h2>Batalkan transaksi</h2>
      <div className={styles.saleBox}>
        <div className={styles.saleTop}>
          <b className="num">{formatRupiah(sale.total)}</b>
          <span className="num">{formatTime(sale.createdAt)}</span>
        </div>
        <small>{items}</small>
      </div>
      <p className={cx(ui.note, styles.cancelNote)}>
        <Icon name="info" size={16} />
        <span>
          Transaksi ditandai batal dan tetap tercatat. Bila salah input, catat ulang transaksi yang
          benar setelah ini.
          {sale.hasVoucher ? " Voucher yang dipakai bisa digunakan lagi." : ""}
        </span>
      </p>
      <Field label="Alasan batal">
        {(id) => (
          <input
            id={id}
            className={cx(form.input, form.body)}
            value={reason}
            required
            minLength={3}
            maxLength={120}
            placeholder="Contoh: Jumlah salah, akan dicatat ulang"
            onChange={(e) => setReason(e.target.value)}
          />
        )}
      </Field>
      <div className={sheetFooter}>
        <button type="submit" className={cx(ui.btn, ui.solid)}>
          Batalkan transaksi
        </button>
      </div>
    </form>
  );
}
