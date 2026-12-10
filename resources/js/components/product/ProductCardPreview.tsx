import { Icon } from "@/components/ui/Icon";
import { formatNumber, formatRupiah } from "@/lib/format";
import { CardHead, PopularTag } from "./ProductCard";
import { ProductVisual } from "./ProductVisual";
import styles from "./product.module.css";

/**
 * Kartu produk versi statis (tanpa tombol aktif) untuk preview di area penjual.
 * Tampilannya sama dengan ProductCard di halaman Jelajahi.
 */
export function ProductCardPreview({
  name,
  price,
  businessName,
  standCode,
  categoryName,
  categorySlug = "",
  color,
  upvotes,
  unavailable,
  popular = null,
  imageUrl = null,
  logoUrl = null,
  description = "",
}: {
  name: string;
  price: number;
  businessName: string;
  standCode: string;
  categoryName: string;
  categorySlug?: string;
  color: string;
  upvotes: number;
  unavailable?: boolean;
  popular?: { label: string; rank: number } | null;
  imageUrl?: string | null;
  logoUrl?: string | null;
  description?: string;
}) {
  return (
    <article className={styles.card} aria-label={`Preview ${name}`} style={{ "--c": `var(--${color})`, opacity: unavailable ? 0.6 : undefined } as React.CSSProperties}>
      <CardHead
        businessName={businessName}
        standCode={standCode}
        logoUrl={logoUrl}
        categoryName={categoryName}
        categorySlug={categorySlug}
        color={color}
      />
      <div className={styles.cardMain}>
        <div className={styles.cardOpen}>
          <ProductVisual name={name || "?"} color={color} src={imageUrl} />
          <span className={styles.cardTitle}>
            <span className={styles.titleName}>
              <b>{name || "Nama produk"}</b>
              <PopularTag popular={popular} />
            </span>
            <span className={`${styles.price} num`}>{formatRupiah(price)}</span>
          </span>
          {description ? <span className={styles.cardDesc}>{description}</span> : null}
        </div>
        <div className={styles.cardFoot}>
          <div className={styles.cardBtns}>
            <span className={styles.upv}>
              <Icon name="up" size={14} />
              <span>Upvote</span>
              <span className={`num ${styles.upvCount}`}>{formatNumber(upvotes)}</span>
            </span>
            <span className={styles.wish}>
              <Icon name="heart" size={15} />
            </span>
          </div>
        </div>
      </div>
    </article>
  );
}
