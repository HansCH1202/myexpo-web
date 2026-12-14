import { Link, router } from "@inertiajs/react";
import { useState } from "react";
import { EmptyCard } from "@/components/product/EmptyCard";
import { StickerTag } from "@/components/product/StickerTag";
import { cx, Tabs, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import type { IconName } from "@/config/site";
import { formatNumber, formatRupiah } from "@/lib/format";
import { formatTime } from "@/lib/time";
import s from "./seller.module.css";

/*
 * Bagian dashboard yang dipakai bersama: dashboard penjual (Penjual/Ringkasan) dan halaman
 * Metrik admin/koordinator (Admin/Metrik). Angka dihitung server (DashboardController::metrics).
 */

export type Values = {
  views: number;
  upvotes: number;
  wishlist: number;
  claims: number;
  checkins: number;
  revenue: number;
  sales: number;
};
export type SeriesKey = "views" | "upvotes" | "wishlist" | "claims" | "checkins";
export type Slot = { key: string; label: string; title: string; values: Record<SeriesKey, number> };

export type Period = {
  value: string;
  options: { value: string; label: string; disabled: boolean }[];
  /** Keterangan periode, mis. "7 hari terakhir". */
  note: string;
  total: Values;
  /** Angka periode pembanding; null bila tab ini tidak bisa dibandingkan. */
  prev: Values | null;
  prevLabel: string | null;
  /** Batang grafik: per jam (tab satu hari) atau per tanggal. */
  slots: Slot[];
  /** Kunjungan profil lewat tautan, per asal; `shares` = tombol Bagikan dipakai. */
  share: { shares: number; rows: { key: string; label: string; value: number }[] };
};

/** Label pojok kanan grafik: peringkat stan di Stand Populer & produk di Popular Today (hari ini). */
export type Highlights = { standRank: number | null; favoriteProducts: { name: string; rank: number }[] };


export type Sales = {
  count: number;
  revenue: number;
  discount: number;
  recent: {
    id: string;
    total: number;
    discount: number;
    /** Potongan dari paket bundling, bukan voucher. */
    isBundle: boolean;
    createdAt: string;
    items: { productName: string; quantity: number }[];
  }[];
};

const tone = (c: string) => ({ "--c": `var(--${c})` }) as React.CSSProperties;

/** Warna grafik: lima gradasi biru (tua -> muda), urut dari batang paling bawah. */
const SERIES: { key: SeriesKey; label: string; color: string }[] = [
  { key: "views", label: "Kunjungan profil", color: "#1d4ed8" },
  { key: "upvotes", label: "Upvote", color: "#3b82f6" },
  { key: "wishlist", label: "Wishlist", color: "#60a5fa" },
  { key: "claims", label: "Voucher diklaim", color: "#93c5fd" },
  { key: "checkins", label: "Check-in", color: "#1e3a8a" },
];

/** Judul, tab periode, tombol Bandingkan, kartu KPI, dan grafik Ringkasan Aktivitas. */
export function PeriodBoard({
  title,
  href,
  period,
  live,
  highlights,
}: {
  title: string;
  /** Alamat halaman ini; tab periode memuat ulang `?periode=` di alamat yang sama. */
  href: string;
  period: Period;
  live: boolean;
  highlights: Highlights;
}) {
  const [compare, setCompare] = useState(false);
  const canCompare = period.prev !== null;
  const showPrev = compare && canCompare;

  // Angka periode dihitung server; hanya prop `period` yang dimuat ulang.
  const pick = (value: string) =>
    router.get(href, { periode: value }, { only: ["period"], preserveState: true, preserveScroll: true, replace: true });

  const kpis: {
    key: keyof Values;
    label: string;
    color: string;
    icon: IconName;
    money?: boolean;
    liveOnly?: boolean;
  }[] = [
    { key: "views", label: "Kunjungan Profil", color: "blue", icon: "user" },
    { key: "upvotes", label: "Upvote Produk", color: "pink", icon: "up" },
    { key: "wishlist", label: "Wishlist", color: "green", icon: "heart" },
    { key: "claims", label: "Voucher Diklaim", color: "orange", icon: "ticket" },
    { key: "revenue", label: "Omzet", color: "yellow", icon: "cash", money: true, liveOnly: true },
  ];
  const fmt = (k: (typeof kpis)[number], n: number) => (k.money ? formatRupiah(n) : formatNumber(n));

  return (
      <section className={s.board}>
        <div className={s.bar}>
          <h1 className={s.boardTitle}>{title}</h1>
          <Tabs label="Periode" fillMobile value={period.value} onChange={pick} options={period.options} />
          <div className={s.barR}>
            <button
              type="button"
              className={s.toggleBtn}
              aria-pressed={showPrev}
              disabled={!canCompare}
              title={
                canCompare
                  ? `Bandingkan dengan ${period.prevLabel}`
                  : period.value.startsWith("day-")
                    ? "Hari 1 belum punya hari acara sebelumnya untuk dibandingkan"
                    : period.value === "event"
                      ? "Pilih Hari 2 dan seterusnya untuk membandingkan dengan hari sebelumnya"
                      : "Pilih Hari ini atau Minggu lalu untuk membandingkan"
              }
              onClick={() => setCompare((v) => !v)}
            >
              <span className={s.toggle} aria-hidden="true" />
              Bandingkan
            </button>
          </div>
        </div>

        <div className={cx(s.card, s.kpis)}>
          {kpis.map((k) => {
            const off = k.liveOnly && !live;
            const value = period.total[k.key];
            const before = showPrev && !off ? period.prev?.[k.key] : undefined;
            const diff = before === undefined ? null : value - before;
            return (
              off ? (
                <div key={k.key} className={cx(s.kpi, s.kpiEmptyCell)}>
                  <EmptyCard compact art="standSoon" title="Belum ada omzet">
                    Tercatat dari kasir saat acara.
                  </EmptyCard>
                </div>
              ) : (
              <div key={k.key} className={s.kpi} style={tone(k.color)}>
                <div className={s.kpiH}>
                  <div className={s.kpiT}>
                    <span className={s.kpiIcon} aria-hidden="true">
                      <Icon name={k.icon} size={16} />
                    </span>
                    {k.label}
                  </div>
                  <div className={s.kpiV}>
                    <strong className="num">{fmt(k, value)}</strong>
                    {diff !== null ? (
                      <span className={cx(s.chg, "num", diff >= 0 ? s.up : s.down)}>
                        {diff >= 0 ? "+" : ""}
                        {fmt(k, diff)}
                      </span>
                    ) : null}
                  </div>
                </div>
                <div className={s.kpiF}>
                  {diff !== null ? (
                    `vs ${period.prevLabel}`
                  ) : k.key === "revenue" ? (
                    <>
                      {period.note}
                      <i className={s.vSep} aria-hidden="true" />
                      {formatNumber(period.total.sales)} transaksi
                    </>
                  ) : (
                    period.note
                  )}
                </div>
              </div>
              )
            );
          })}
        </div>

        <ActivityChart slots={period.slots} live={live} wide={period.value === "all"} highlights={highlights} />
      </section>
  );
}

/* --- Grafik batang ringkasan aktivitas (port dari versi Next.js, tanpa data contoh) --- */

function ActivityChart({
  slots,
  live,
  wide,
  highlights,
}: {
  slots: Slot[];
  live: boolean;
  wide: boolean;
  highlights: Highlights;
}) {
  const fav = highlights.favoriteProducts;
  const [active, setActive] = useState<number | null>(null);
  const series = SERIES.filter((x) => live || x.key !== "checkins");
  const totals = slots.map((sl) => series.reduce((n, x) => n + sl.values[x.key], 0));
  const rawStep = Math.max(...totals, 1) / 4;
  const pow = 10 ** Math.floor(Math.log10(rawStep));
  const step = Math.max(1, ([1, 2, 2.5, 5, 10].find((m) => m * pow >= rawStep) ?? 10) * pow);
  const max = step * 4;
  const ticks = [0, step, step * 2, step * 3, max];
  const idx = active !== null && active < slots.length ? active : slots.length - 1;
  const d = slots[idx];
  const H = 200;
  if (!d) return null;

  return (
    <div className={cx(s.card, s.pad, s.chartCard)}>
      <div className={cx(s.cardH, s.chartHead)}>
        <h2>Ringkasan Aktivitas</h2>
        <div className={s.legend}>
          {series.map((x) => (
            <span key={x.key}>
              <i style={{ background: x.color }} />
              {x.label}
            </span>
          ))}
        </div>
        {highlights.standRank || fav.length ? (
          <div className={s.highlights}>
            {highlights.standRank ? (
              <StickerTag
                color="orange"
                icon="trophy"
                iconSize={14}
                title="Peringkat stan di papan Stand Populer hari ini (check-in unik)"
              >
                Stand Populer #{highlights.standRank}
              </StickerTag>
            ) : null}
            {fav.length ? (
              <StickerTag
                color="orange"
                icon="trophy"
                iconSize={14}
                title={`Masuk Popular Today: ${fav.map((f) => `${f.name} (#${f.rank})`).join(", ")}`}
              >
                Produk Favorit #{fav[0].rank}
              </StickerTag>
            ) : null}
          </div>
        ) : null}
      </div>
      <div className={s.chartWrap}>
        <div className={s.chart} style={{ minWidth: Math.max(520, slots.length * 34) }}>
          <div className={s.yax}>
            {ticks.map((t) => (
              <span key={t} className="num" style={{ bottom: `${(t / max) * 100}%` }}>
                {t >= 1000 ? `${(t / 1000).toLocaleString("id-ID", { maximumFractionDigits: 1 })}rb` : t}
              </span>
            ))}
          </div>
          <div className={s.plot} onMouseLeave={() => setActive(null)}>
            {ticks.slice(1).map((t) => (
              <div key={t} className={cx(s.gl, t === max && s.glTop)} style={{ bottom: `${(t / max) * 100}%` }} />
            ))}
            <div className={s.cols}>
              {slots.map((sl, i) => {
                const on = i === idx;
                return (
                  <div
                    key={sl.key}
                    className={cx(s.col, on && s.colOn)}
                    tabIndex={0}
                    aria-label={`${sl.title}: ${series.map((x) => `${sl.values[x.key]} ${x.label}`).join(", ")}`}
                    onMouseEnter={() => setActive(i)}
                    onFocus={() => setActive(i)}
                  >
                    <div className={s.stack}>
                      {series.map((x) =>
                        sl.values[x.key] ? (
                          <div
                            key={x.key}
                            style={{
                              height: `${(sl.values[x.key] / max) * H}px`,
                              backgroundColor: on
                                ? x.color
                                : `color-mix(in srgb, ${x.color} 35%, var(--panel))`,
                            }}
                          />
                        ) : null,
                      )}
                    </div>
                  </div>
                );
              })}
            </div>
            {/* Jam/hari tanpa aktivitas: tidak ada kartu keterangan. */}
            {totals[idx] > 0 ? (
            <div
              className={s.tip}
              style={{
                left: `calc(${((idx + 0.5) / slots.length) * 100}% ${idx > slots.length / 2 ? "- 190px" : "+ 20px"})`,
                top: 0,
              }}
            >
              <div className={s.when}>{d.title}</div>
              {[...series].reverse().map((x) => (
                <div key={x.key}>
                  <i style={{ background: x.color }} />
                  {x.label}
                  <b className="num">{formatNumber(d.values[x.key])}</b>
                </div>
              ))}
            </div>
            ) : null}
          </div>
          <div className={s.xax}>
            {slots.map((sl, i) => (
              <span key={sl.key} className={cx("num", i === idx && s.xOn)}>
                {wide && i % 3 !== 0 && i !== slots.length - 1 ? "" : sl.label}
              </span>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}

export function SalesCell({
  live,
  sales,
  title = "Penjualan Hari Ini",
  kasirHref = "/penjual/kasir",
  className,
}: {
  live: boolean;
  sales: Sales;
  title?: string;
  /** Tautan ke Kasir di judul kartu; null = tanpa tautan (mis. tampilan admin). */
  kasirHref?: string | null;
  className?: string;
}) {
  return (
    <div className={cx(s.cell, s.w3, s.salesCell, className)}>
      <div className={s.cardH}>
        <h3>{title}</h3>
        <span className={cx(s.count, "num")} title="Jumlah transaksi hari ini">
          {formatNumber(live ? sales.count : 0)}
        </span>
        {kasirHref ? (
          <Link href={kasirHref} className={ui.link}>
            Kasir <Chevron />
          </Link>
        ) : null}
      </div>
      {live && sales.count ? (
        <>
          <div className={s.tiles}>
            <div>
              <span>Omzet</span>
              <b className="num">{formatRupiah(sales.revenue)}</b>
            </div>
            <div>
              <span>Transaksi</span>
              <b className="num">{formatNumber(sales.count)}</b>
            </div>
            {sales.discount ? (
              <div>
                <span>Potongan</span>
                <b className="num">{formatRupiah(sales.discount)}</b>
              </div>
            ) : null}
          </div>
          {/* Transaksi terakhir hari ini. */}
          <ul className={s.txList}>
            {sales.recent.map((x) => (
              <li key={x.id}>
                <div className={s.txTop}>
                  <b className="num">{formatRupiah(x.total)}</b>
                  <span className="num">
                    {formatTime(x.createdAt)}
                  </span>
                </div>
                <small>
                  {x.items.map((i) => `${i.quantity}× ${i.productName}`).join(", ")}
                  {x.discount > 0 ? ` · ${x.isBundle ? "paket" : "voucher"} −${formatRupiah(x.discount)}` : ""}
                </small>
              </li>
            ))}
          </ul>
        </>
      ) : (
        <div className={s.cellEmpty}>
          <EmptyCard compact art="standSoon" title={live ? "Belum ada transaksi" : "Kasir belum dibuka"}>
            {live ? "Transaksi dari kasir hari ini akan tampil di sini." : "Pencatatan penjualan di kasir dimulai saat acara."}
          </EmptyCard>
        </div>
      )}
    </div>
  );
}

export /** Panah kecil (chevron) untuk tautan di judul kartu. */
function Chevron() {
  return (
    <svg className={s.chev} width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="m9 6 6 6-6 6" />
    </svg>
  );
}

