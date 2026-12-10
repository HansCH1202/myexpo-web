import { Icon } from "@/components/ui/Icon";
import styles from "./product.module.css";

/** Label produk populer (lihat productPopularity). Tidak tampil bila null. */
export function PopularBadge({
  badge,
  short = false,
}: {
  badge: { label: string; rank: number } | null;
  /** Versi ringkas untuk gambar kecil: ikon + peringkat saja (label lengkap di tooltip). */
  short?: boolean;
}) {
  if (!badge) return null;
  const full = `${badge.label} #${badge.rank}`;
  return (
    <span className={styles.popular} title={full} aria-label={short ? full : undefined}>
      <Icon name="trophy" size={12} />
      {short ? null : <>{badge.label} </>}
      <b className="num">#{badge.rank}</b>
    </span>
  );
}
