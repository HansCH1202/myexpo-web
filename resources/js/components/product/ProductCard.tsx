import { formatRupiah } from "@/lib/format";
import { Icon } from "@/components/ui/Icon";
import { StickerTag } from "./StickerTag";
import { categoryIcon } from "./categoryIcon";
import { UpvoteButton, WishButton } from "./ProductButtons";
import { useProductSheet } from "./ProductSheet";
import { ProductVisual } from "./ProductVisual";
import type { ProductView } from "./types";
import styles from "./product.module.css";

/**
 * Kartu produk: bingkai abu-abu berisi kepala (logo + nama bisnis + stan, label di kanan)
 * dan kartu putih di dalamnya (foto, nama produk, harga, tombol).
 */
/**
 * Kartu produk. `inline`: di HP pun brand tetap di samping logo dan harga sejajar nama
 * (teks panjang dipotong "..."), dipakai kartu pajangan di banner Beranda.
 */
export function ProductCard({ product, inline = false }: { product: ProductView; inline?: boolean }) {
  const openProduct = useProductSheet();
  const { business, category } = product;

  return (
    <article className={inline ? `${styles.card} ${styles.cardInline}` : styles.card} style={{ "--c": `var(--${category.color})` } as React.CSSProperties}>
      <CardHead
        businessName={business.name}
        standCode={business.standCode}
        logoUrl={business.logoUrl}
        categoryName={category.name}
        categorySlug={category.slug}
        color={category.color}
      />
      <div className={styles.cardMain}>
        <button type="button" className={styles.cardOpen} onClick={() => openProduct(product.id)}>
          <ProductVisual name={product.name} color={category.color} src={product.imageUrl}>
            {inline ? null : (
              <>
                {/* HP: label kategori di pojok kiri atas foto. */}
                <span className={styles.visCat}>
                  <StickerTag color={category.color} icon={categoryIcon(category.slug)} iconSize={16}>
                    {category.name}
                  </StickerTag>
                </span>
              </>
            )}
          </ProductVisual>
          <span className={styles.cardTitle}>
            <span className={styles.titleName}>
              <b>{product.name}</b>
              <span className={styles.popTitle}>
                <PopularTag popular={product.popular} />
              </span>
            </span>
            {product.demoUrl ? (
              <span className={styles.demoTag}>
                <Icon name="link" size={13} />
                Demo web
              </span>
            ) : (
              <span className={`${styles.price} num`}>{formatRupiah(product.price)}</span>
            )}
            {/* HP: label populer di kanan, sejajar nama produk. */}
            {!inline && product.popular ? (
              <span className={styles.popSide}>
                <PopularTag popular={product.popular} />
              </span>
            ) : null}
          </span>
          {product.description ? <span className={styles.cardDesc}>{product.description}</span> : null}
        </button>
        <div className={styles.cardFoot}>
          <div className={styles.cardBtns}>
            <UpvoteButton product={product} withLabel soft />
            <WishButton product={product} />
          </div>
        </div>
      </div>
    </article>
  );
}

/** Kepala kartu produk (dipakai juga oleh ProductCardPreview di area penjual). */
export function CardHead({
  businessName,
  standCode,
  logoUrl,
  categoryName,
  categorySlug,
  color,
  tag = true,
  aside,
}: {
  businessName: string;
  standCode: string;
  logoUrl: string | null;
  categoryName: string;
  categorySlug: string;
  color: string;
  /** Tampilkan label kategori di kanan (detail produk menampilkannya di tempat lain). */
  tag?: boolean;
  /** Isi tambahan di kanan, mis. status stan saat hari acara. */
  aside?: React.ReactNode;
}) {
  return (
    <header className={styles.cardHead}>
      <span className={styles.logo} style={{ "--c": `var(--${color})` } as React.CSSProperties}>
        {logoUrl ? <img src={logoUrl} alt="" /> : initials(businessName)}
      </span>
      <span className={styles.brand}>
        <b>{businessName}</b>
        {standCode ? <small>Stan {standCode}</small> : null}
      </span>
      {tag || aside ? (
        <span className={styles.headTags}>
          {tag ? (
            <StickerTag color={color} icon={categoryIcon(categorySlug)} iconSize={16}>
              {categoryName}
            </StickerTag>
          ) : null}
          {aside}
        </span>
      ) : null}
    </header>
  );
}

/** Label peringkat populer (ikon piala + #N) di samping nama produk. */
export function PopularTag({ popular }: { popular: { label: string; rank: number } | null }) {
  if (!popular) return null;
  return (
    <StickerTag color="orange" icon="trophy" iconSize={16} title={`${popular.label} #${popular.rank}`}>
      #{popular.rank}
    </StickerTag>
  );
}

/** Inisial bisnis (maks. 2 huruf) bila belum ada logo. */
function initials(name: string) {
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((w) => w[0]!.toUpperCase())
    .join("");
}

export function ProductGrid({ products }: { products: ProductView[] }) {
  return (
    <div className={styles.grid}>
      {products.map((p) => (
        <ProductCard key={p.id} product={p} />
      ))}
    </div>
  );
}
