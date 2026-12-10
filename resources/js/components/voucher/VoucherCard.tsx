import { Link } from "@inertiajs/react";
import { useId } from "react";
import { useVisitorAction } from "@/components/product/useVisitorAction";
import { QuotaBar, ui, cx } from "@/components/ui/Controls";
import productStyles from "@/components/product/product.module.css";
import { Icon } from "@/components/ui/Icon";
import { formatNumber } from "@/lib/format";
import { formatDate, formatTime } from "@/lib/time";
import { voucherBenefit } from "@/lib/voucher-rules";
import type { VoucherView } from "./types";
import styles from "./voucher.module.css";

/**
 * Kartu Voucher Drop. Klaim dikirim ke server (fungsi database claim_voucher
 * mengunci kuota); klaim ulang mengembalikan kode yang sama.
 */
export function VoucherCard({
  voucher,
  showSource = true,
}: {
  voucher: VoucherView;
  /** Asal voucher (nama stan). Di detail bisnis tidak perlu karena sudah jelas. */
  showSource?: boolean;
}) {
  const { run, busy } = useVisitorAction();
  const gradId = `sash-${useId().replace(/:/g, "")}`;
  const { business, mine } = voucher;
  const color = business.color;
  const available = !voucher.soldOut && !voucher.notStarted && !voucher.ended;

  const status = mine
    ? mine.status === "redeemed"
      ? { label: "Sudah ditebus", color: "muted" }
      : { label: "Diklaim", color: "up" }
    : voucher.soldOut
      ? { label: "Kuota habis", color: "muted" }
      : voucher.ended
        ? { label: "Klaim berakhir", color: "muted" }
        : voucher.notStarted
          ? { label: `Buka ${formatTime(voucher.claimStartsAt)}`, color: "blue" }
          : { label: "Tersedia", color: "orange" };

  return (
    <article className={styles.card} style={{ "--c": `var(--${color})` } as React.CSSProperties}>
      {/* Selempang status di pojok kanan atas, gaya stiker seperti label di kartu produk. */}
      <span className={styles.sashWrap} style={{ "--s": `var(--${status.color})` } as React.CSSProperties}>
        <svg className={styles.ribbon} viewBox="0 0 84 84" width="84" height="84" aria-hidden="true">
          <defs>
            <linearGradient id={gradId} x1="0" y1="0" x2="1" y2="1">
              <stop offset="0" style={{ stopColor: "color-mix(in srgb, var(--c) 12%, #f8f5f0)" }} />
              <stop offset="1" style={{ stopColor: "color-mix(in srgb, var(--c) 26%, #eee8df)" }} />
            </linearGradient>
          </defs>
          <path d="M7 0H38Q41 0 43.1 2.1L81.9 40.9Q84 43 84 46V77Z" fill={`url(#${gradId})`} />
          {/* Tepi luar terang, tepi dalam lebih gelap: kesan pita tebal. */}
          <path d="M42.4 3.3L80.7 41.6" stroke="rgba(255,255,255,0.75)" strokeWidth="1" fill="none" />
          <path d="M7.4 0.4L83.6 76.6" style={{ stroke: "color-mix(in srgb, var(--c) 45%, #cbbfae)" }} strokeWidth="1" fill="none" />
        </svg>
        <span className={styles.sashText}>{status.label}</span>
      </span>
      {showSource ? (
        <div className={styles.head}>
          <Link href={`/bisnis/${business.slug}`} className={styles.source}>
            <span className={styles.logo} aria-hidden="true">
              {business.logoUrl ? <img src={business.logoUrl} alt="" /> : business.name.slice(0, 1).toUpperCase()}
            </span>
            <span>
              {business.name}
              {business.standCode ? ` – Stan ${business.standCode}` : ""}
            </span>
          </Link>
        </div>
      ) : null}
      <b className={styles.title}>{voucher.title}</b>
      <p className={ui.note}>
        {voucherBenefit(voucher)}. {voucher.terms} Tebus s.d. {formatDate(voucher.redeemUntil)}.
      </p>
      {/* Sudah diklaim: bar kuota disembunyikan, kotak kode mengisi tempatnya (tinggi kartu sama). */}
      {mine ? null : (
        <div className={styles.quota}>
          <div>
            <span>Sudah diklaim</span>
            <span className="num">
              {formatNumber(voucher.claimedCount)} / {formatNumber(voucher.quota)}
            </span>
          </div>
          <QuotaBar value={voucher.claimedCount} max={voucher.quota} color={color} />
        </div>
      )}
      {mine ? (
        <div className={styles.code}>
          <span>
            <b>{mine.code}</b>
            <small>{mine.status === "redeemed" ? "Sudah dipakai" : "Tunjukkan atau sebutkan kode ini di kasir stan"}</small>
          </span>
        </div>
      ) : (
        <button
          type="button"
          className={available ? cx(productStyles.cta, styles.claim) : ui.btn}
          disabled={!available || busy}
          onClick={() => run("post", `/voucher/${voucher.id}/klaim`)}
        >
          <Icon name="ticket" size={14} />
          {available ? "Klaim voucher" : status.label}
        </button>
      )}
    </article>
  );
}

/** Angka jumlah berbingkai di samping judul section (Voucher, Katalog). */
export function CountBadge({ count }: { count: number }) {
  return <span className={`${styles.count} num`}>{formatNumber(count)}</span>;
}

export function VoucherGrid({ vouchers, showSource = true }: { vouchers: VoucherView[]; showSource?: boolean }) {
  return (
    // Tanpa baris asal = halaman detail bisnis: maks. 2 voucher per baris, selebar sisa ruang.
    <div className={showSource ? styles.grid : cx(styles.grid, styles.gridWide)}>
      {vouchers.map((v) => (
        <VoucherCard key={v.id} voucher={v} showSource={showSource} />
      ))}
    </div>
  );
}
