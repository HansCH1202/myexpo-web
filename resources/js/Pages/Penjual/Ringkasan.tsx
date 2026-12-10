import { Head, Link } from "@inertiajs/react";
import { useState } from "react";
import { ProductVisual } from "@/components/product/ProductVisual";
import { cx, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { formatNumber } from "@/lib/format";
import type { Voucher } from "@/lib/types";
import { Chevron, PeriodBoard, SalesCell, type Highlights, type Period, type Sales } from "./parts/Metrics";
import { VoucherStatusTag, voucherStatus } from "./parts/VoucherStatusTag";
import s from "./parts/seller.module.css";

type Poll = { question: string; total: number; options: { label: string; votes: number }[] } | null;

type Props = {
  color: string;
  live: boolean;
  period: Period;
  poll: Poll;
  highlights: Highlights;
  stats: { checkinsToday: number; checkinsTotal: number; upvotesToday: number; upvotesTotal: number };
  products: { id: string; name: string; upvotes: number; upvotesToday: number; imageUrl: string | null }[];
  vouchers: (Voucher & { redeemed: number })[];
  sales: Sales;
};

const MAX_ROWS = 5;
/**
 * Dashboard penjual dengan angka asli dari database. Versi demo memakai statistik
 * contoh (dan QA_ALL_DAYS); di sini tidak ada data contoh sama sekali.
 */
export default function Ringkasan({ color, live, period, highlights, products, vouchers, sales }: Props) {
  return (
    <>
      <Head title="Dashboard" />
      <PeriodBoard title="Dashboard" href="/penjual" period={period} live={live} highlights={highlights} />

      <div className={s.grid}>
        <UpvoteCell products={products} color={color} />
        <SalesCell live={live} sales={sales} />
        <VoucherCell vouchers={vouchers} />
      </div>
    </>
  );
}

function More({ n, href, noun }: { n: number; href: string; noun: string }) {
  return n > 0 ? (
    <Link href={href} className={s.more}>
      +{n} {noun} lainnya
    </Link>
  ) : null;
}

function UpvoteCell({ products, color }: { products: Props["products"]; color: string }) {
  const [showTotal, setShowTotal] = useState(false);
  const rows = products
    .map((p) => ({ p, v: showTotal ? p.upvotes : p.upvotesToday }))
    .sort((a, b) => b.v - a.v);
  return (
    <div className={cx(s.cell, s.w3)}>
      <div className={s.cardH}>
        <h3>Upvote per Produk</h3>
        <button
          type="button"
          className={s.toggleBtn}
          aria-pressed={showTotal}
          title="Total upvote sejak awal"
          onClick={() => setShowTotal((v) => !v)}
        >
          <span className={s.toggle} aria-hidden="true" />
          Total
        </button>
      </div>
      {rows.length ? (
        <ul className={s.prows}>
          {rows.slice(0, MAX_ROWS).map(({ p, v }) => (
            <li key={p.id} className={s.prow}>
              <ProductVisual name={p.name} color={color} size="xs" src={p.imageUrl} />
              <div className={s.prowBody}>
                <div className={s.prowTop}>
                  <span>{p.name}</span>
                  <span className={cx(s.votePill, "num")} title={`${formatNumber(v)} upvote`}>
                    <Icon name="up" size={13} />
                    {formatNumber(v)}
                    <span className={s.voteWord}>upvote</span>
                  </span>
                </div>
              </div>
            </li>
          ))}
        </ul>
      ) : (
        <div className={s.empty}>
          <Icon name="box" size={28} />
          Belum ada produk.
          <Link href="/penjual/produk" className={cx(ui.btn, ui.solid, ui.sm)}>
            Tambah produk
          </Link>
        </div>
      )}
      <More n={rows.length - MAX_ROWS} href="/penjual/produk" noun="produk" />
    </div>
  );
}

// Tiga warna biru, sama dengan batang grafik Ringkasan Aktivitas.
const VOUCHER_PARTS = [
  { k: "Ditebus", c: "#1d4ed8" },
  { k: "Belum ditebus", c: "#60a5fa" },
  { k: "Sisa kuota", c: "#bfdbfe" },
] as const;

function VoucherCell({ vouchers }: { vouchers: Props["vouchers"] }) {
  if (!vouchers.length) {
    return (
      <div className={cx(s.cell, s.w3)}>
        <div className={s.cardH}>
          <h3>Voucher Drop</h3>
        </div>
        <div className={s.empty}>
          <Icon name="ticket" size={28} />
          Belum ada voucher. Voucher Drop opsional.
          <Link href="/penjual/voucher" className={cx(ui.btn, ui.solid, ui.sm)}>
            Buat voucher
          </Link>
        </div>
      </div>
    );
  }
  const rows = vouchers
    .map((v) => {
      const redeemed = Math.min(v.redeemed, v.claimedCount);
      return { v, status: voucherStatus(v), n: [redeemed, v.claimedCount - redeemed, Math.max(v.quota - v.claimedCount, 0)] };
    })
    .sort((a, b) => a.status.rank - b.status.rank || b.v.claimedCount - a.v.claimedCount);
  const claimed = rows.reduce((n, r) => n + r.v.claimedCount, 0);
  const redeemed = rows.reduce((n, r) => n + r.n[0], 0);

  return (
    <div className={cx(s.cell, s.w3)}>
      <div className={s.cardH}>
        <h3>Voucher Drop</h3>
        <span className={cx(s.count, "num")} title="Jumlah voucher">
          {vouchers.length}
        </span>
        {/* Keterangan warna bar, di samping jumlah voucher. */}
        <div className={cx(s.legend, s.legendH)}>
          {VOUCHER_PARTS.map((p) => (
            <span key={p.k}>
              <i style={{ background: p.c }} />
              {p.k}
            </span>
          ))}
        </div>
        <Link href="/penjual/voucher" className={ui.link}>
          Kelola <Chevron />
        </Link>
      </div>
      <div className={cx(s.tiles, s.vTiles)}>
        <div>
          <span>Diklaim</span>
          <b className="num">{formatNumber(claimed)}</b>
        </div>
        <div>
          <span>Ditebus</span>
          <b className="num">{formatNumber(redeemed)}</b>
        </div>
      </div>
      <ul className={s.vitems}>
        {rows.slice(0, 3).map(({ v, status, n }) => (
          <li key={v.id} className={cx(!v.isActive && s.muted)}>
            <div className={s.vTop}>
              <b>{v.title}</b>
              <span className={s.highlights}>
                <VoucherStatusTag status={status} />
              </span>
            </div>
            <div className={s.stackBar} role="img" aria-label={VOUCHER_PARTS.map((p, i) => `${p.k} ${n[i]}`).join(", ")}>
              {VOUCHER_PARTS.map((p, i) => (n[i] ? <span key={p.k} style={{ flex: n[i], background: p.c }} /> : null))}
            </div>
            <div className={s.vSub}>
              <span className="num">
                <b>{formatNumber(n[0])}</b> ditebus
              </span>
              <i className={s.vSep} aria-hidden="true" />
              <span className="num">
                <b>{formatNumber(v.claimedCount)}</b>/{formatNumber(v.quota)} diklaim
              </span>
            </div>
          </li>
        ))}
      </ul>
      <More n={rows.length - 3} href="/penjual/voucher" noun="voucher" />
    </div>
  );
}
