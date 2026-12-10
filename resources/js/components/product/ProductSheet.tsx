import { Link, usePage } from "@inertiajs/react";
import { createContext, useCallback, useContext, useState } from "react";
import { standStatusLabel } from "@/components/business/StatusPill";
import { ui, cx } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { Sheet } from "@/components/ui/Sheet";
import { useToast } from "@/components/ui/Toast";
import { demoHost, formatRupiah, safeDemoUrl } from "@/lib/format";
import { UpvoteButton, WishButton } from "./ProductButtons";
import { CardHead } from "./ProductCard";
import { StickerTag } from "./StickerTag";
import { categoryIcon } from "./categoryIcon";
import { ProductVisual } from "./ProductVisual";
import type { ProductView } from "./types";
import styles from "./product.module.css";
import { shareBusiness } from "@/lib/share";

const ProductSheetContext = createContext<(id: string) => void>(() => {});

/** Buka detail produk dari komponen mana pun. */
export function useProductSheet() {
  return useContext(ProductSheetContext);
}

/**
 * Lembar detail produk. Datanya diambil dari prop halaman `products`
 * (setiap halaman pengunjung yang menampilkan produk mengirim daftar itu),
 * jadi angka upvote dan status wishlist ikut terbarui setelah aksi.
 */
export function ProductSheetProvider({ children }: { children: React.ReactNode }) {
  const [productId, setProductId] = useState<string | null>(null);
  const open = useCallback((id: string) => setProductId(id), []);

  return (
    <ProductSheetContext value={open}>
      {children}
      <Sheet open={productId !== null} onClose={() => setProductId(null)} title="Detail produk">
        {productId ? <ProductDetail productId={productId} onNavigate={() => setProductId(null)} /> : null}
      </Sheet>
    </ProductSheetContext>
  );
}

function ProductDetail({ productId, onNavigate }: { productId: string; onNavigate: () => void }) {
  const props = usePage().props as { products?: ProductView[]; live?: boolean; event?: { day: number | null } };
  const toast = useToast();
  const product = props.products?.find((p) => p.id === productId);
  if (!product) return <p>Produk tidak ditemukan.</p>;
  const { business, category } = product;
  // Status stan (Buka/Terbatas/Habis) hanya ditampilkan saat hari acara.
  const live = props.live ?? (props.event ? props.event.day !== null : false);

  const share = () =>
    shareBusiness({
      slug: business.slug,
      title: product.name,
      source: "produk",
      onCopied: () => toast("Tautan disalin", "copy"),
    });

  return (
    <div className={styles.detail}>
      <div className={styles.detailPhoto}>
        <ProductVisual name={product.name} color={category.color} size="lg" src={product.imageUrl} />
      </div>
      <div className={styles.detailBody}>
        <div className={styles.tags}>
          <StickerTag color={category.color} icon={categoryIcon(category.slug)} iconSize={16}>
            {category.name}
          </StickerTag>
          {product.popular ? (
            <StickerTag color="orange" icon="trophy" iconSize={16}>
              {product.popular.label} #{product.popular.rank}
            </StickerTag>
          ) : null}
        </div>
        <div className={styles.detailTitle}>
          <h2>{product.name}</h2>
          {product.demoUrl ? null : <div className={`${styles.detailPrice} num`}>{formatRupiah(product.price)}</div>}
        </div>
        <p className={styles.desc}>{product.description}</p>
        {safeDemoUrl(product.demoUrl) ? (
          <a
            href={safeDemoUrl(product.demoUrl)!}
            target="_blank"
            rel="noopener noreferrer nofollow"
            className={cx(ui.btn, ui.solid, styles.demoBtn)}
          >
            <Icon name="link" size={14} />
            Kunjungi web · {demoHost(product.demoUrl!)}
          </a>
        ) : null}
        {/* Bisnis & stan: kartu seperti di Jelajahi (logo + nama bisnis + stan). */}
        <div className={cx(styles.card, styles.detailCard)} style={{ "--c": `var(--${category.color})` } as React.CSSProperties}>
          <CardHead
            businessName={business.name}
            standCode={business.standCode}
            logoUrl={business.logoUrl}
            categoryName={category.name}
            categorySlug={category.slug}
            color={category.color}
            tag={false}
            aside={
              <>
                <Link href={`/peta?stan=${business.standCode}&batch=${business.batch}`} className={styles.mapLink} onClick={onNavigate}>
                  <Icon name="map" size={14} />
                  Lihat di peta
                </Link>
              </>
            }
          />
          {/* Hari acara: status stan menempel di bawah logo (gaya label). */}
          {live ? (
            <span className={cx(styles.logoStatus, styles.tagOnLogo)}>
              <StickerTag color={standStatusLabel[business.standStatus].color}>{standStatusLabel[business.standStatus].label}</StickerTag>
            </span>
          ) : null}
        </div>
        <div className={styles.actions}>
          <Link href={`/bisnis/${business.slug}`} className={cx(ui.btn, styles.grow, styles.detailCta)} onClick={onNavigate}>
            <Icon name="store" size={14} />
            Detail bisnis
          </Link>
          <span className={styles.grow}>
            <UpvoteButton product={product} withLabel outline />
          </span>
          <WishButton product={product} />
          <button type="button" className={cx(ui.btn, styles.iconBtn)} onClick={share} aria-label="Salin tautan" title="Salin tautan">
            <Icon name="link" size={15} />
          </button>
        </div>
      </div>
    </div>
  );
}
