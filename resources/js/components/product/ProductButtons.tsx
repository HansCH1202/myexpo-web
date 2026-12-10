import { useState } from "react";
import { Icon } from "@/components/ui/Icon";
import { formatNumber } from "@/lib/format";
import type { ProductView } from "./types";
import { useVisitorAction } from "./useVisitorAction";
import styles from "./product.module.css";

export function UpvoteButton({
  product,
  count,
  withLabel = false,
  soft = false,
  outline = false,
}: {
  product: ProductView;
  /** Angka yang ditampilkan; default upvote hari ini (product.upvotes). */
  count?: number;
  /** Tampilkan teks "Upvote"; bila sudah di-upvote, tombol jadi hitam (gaya tombol utama). */
  withLabel?: boolean;
  /** Saat sudah di-upvote: gaya semi aktif (garis & ikon berwarna), bukan hitam penuh. */
  soft?: boolean;
  /** Papan ranking: putih bergaris abu + bayangan tipis; sudah di-upvote = garis, ikon, angka biru. */
  outline?: boolean;
}) {
  const { run, busy } = useVisitorAction();
  const on = product.upvoted;

  return (
    <button
      type="button"
      className={[
        styles.upv,
        outline && styles.upvOutline,
        on ? (outline ? styles.upvOutlineOn : withLabel && !soft ? styles.upvSolid : soft ? styles.upvSoft : styles.upvOn) : "",
      ]
        .filter(Boolean)
        .join(" ")}
      aria-pressed={on}
      aria-label={`Upvote ${product.name}`}
      disabled={busy}
      onClick={() => run(on ? "delete" : "post", `/produk/${product.id}/upvote`)}
    >
      <Icon name="up" size={14} />
      {withLabel ? <span>Upvote</span> : null}
      <span className={withLabel ? `num ${styles.upvCount}` : "num"}>{formatNumber(count ?? product.upvotes)}</span>
    </button>
  );
}

export function WishButton({ product, withLabel = false }: { product: ProductView; withLabel?: boolean }) {
  const { run, busy } = useVisitorAction();
  const on = product.wished;
  /** Naik setiap kali produk disimpan; dipakai sebagai key supaya animasi diputar ulang. */
  const [burst, setBurst] = useState(0);

  return (
    <button
      type="button"
      className={withLabel ? `${on ? styles.upvOn : ""} ${styles.upv}` : on ? `${styles.wish} ${styles.wishOn}` : styles.wish}
      aria-pressed={on}
      aria-label={withLabel ? undefined : `Simpan ${product.name} ke wishlist`}
      disabled={busy}
      onClick={() => {
        if (!on) {
          setBurst((n) => n + 1);
        }
        run(on ? "delete" : "post", `/produk/${product.id}/wishlist`);
      }}
    >
      <span key={burst} className={burst > 0 ? `${styles.heart} ${styles.heartPop}` : styles.heart}>
        <Icon name="heart" size={15} />
      </span>
      {burst > 0 ? (
        <span key={`b${burst}`} className={styles.burst} aria-hidden="true">
          {BURST_ANGLES.map((deg, i) => (
            <span key={deg} className={styles.burstHeart} style={{ "--a": `${deg}deg`, "--d": `${i % 2 ? 22 : 28}px` } as React.CSSProperties}>
              <Icon name="heart" size={i % 2 ? 7 : 9} />
            </span>
          ))}
        </span>
      ) : null}
      {withLabel ? (on ? "Tersimpan" : "Simpan") : null}
    </button>
  );
}

/** Arah hati-hati kecil yang terlempar saat produk disimpan (derajat, 0 = ke atas). */
const BURST_ANGLES = [0, 45, 90, 135, 180, 225, 270, 315];
