import { Link } from "@inertiajs/react";
import { useRef, useState } from "react";
import { cx } from "@/components/ui/Controls";
import { VoucherCard } from "./VoucherCard";
import type { VoucherView } from "./types";
import styles from "./carousel.module.css";

/**
 * Beberapa Voucher Drop yang bisa digeser ke samping (Beranda, Jelajahi).
 * Titik di bawah menunjukkan posisi dan bahwa daftar bisa di-swipe.
 * Chevron di samping judul ("lihat selengkapnya") menuju daftar lengkap di Aktivitas (#voucher).
 */
export function VoucherCarousel({ vouchers, title = "Voucher Drop" }: { vouchers: VoucherView[]; title?: string }) {
  const rowRef = useRef<HTMLDivElement>(null);
  const [active, setActive] = useState(0);
  if (!vouchers.length) return null;

  const onScroll = () => {
    const row = rowRef.current;
    if (!row) return;
    const first = row.firstElementChild as HTMLElement | null;
    const step = first ? first.offsetWidth + 12 : row.clientWidth;
    const atEnd = row.scrollLeft + row.clientWidth >= row.scrollWidth - 4;
    setActive(atEnd ? vouchers.length - 1 : Math.round(row.scrollLeft / step));
  };
  const goTo = (i: number) => {
    const el = rowRef.current?.children[i] as HTMLElement | undefined;
    el?.scrollIntoView({ behavior: "smooth", block: "nearest", inline: "start" });
  };

  return (
    <section className={styles.wrap} aria-label={title}>
      <div className={styles.head}>
        <h2 className={styles.title}>{title}</h2>
        {/* Chevron "lihat selengkapnya", sama seperti judul Ranking Hari Ini di Beranda. */}
        <Link href="/aktivitas#voucher" className={styles.more} aria-label="Lihat semua voucher">
          <svg className={styles.moreIc} viewBox="0 0 24 24" aria-hidden="true">
            <path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
          </svg>
        </Link>
      </div>
      <div ref={rowRef} className={styles.row} onScroll={onScroll}>
        {vouchers.map((v) => (
          <div key={v.id} className={styles.item}>
            <VoucherCard voucher={v} />
          </div>
        ))}
      </div>
      {vouchers.length > 1 ? (
        <div className={styles.dots} role="tablist" aria-label="Geser untuk voucher lain">
          {vouchers.map((v, i) => (
            <button
              key={v.id}
              type="button"
              role="tab"
              aria-selected={i === active}
              aria-label={`Voucher ${i + 1} dari ${vouchers.length}`}
              className={cx(styles.dot, i === active && styles.dotOn)}
              onClick={() => goTo(i)}
            />
          ))}
        </div>
      ) : null}
    </section>
  );
}
