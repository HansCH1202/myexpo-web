
import { Link } from "@inertiajs/react";
import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { PopularBadge } from "@/components/product/PopularBadge";
import { ProductVisual } from "@/components/product/ProductVisual";
import { StickerTag } from "@/components/product/StickerTag";
import { categoryIcon } from "@/components/product/categoryIcon";
import { cx, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { useToast } from "@/components/ui/Toast";
import { formatNumber, formatRupiah } from "@/lib/format";
import type { Business, Category, Product } from "@/lib/types";
import productStyles from "@/components/product/product.module.css";
import styles from "./feed.module.css";
import { shareBusiness } from "@/lib/share";

/*
 * Bagian-bagian postingan yang dipakai bersama oleh PostCard (beranda, aktif)
 * dan PostPreview (area penjual, statis), supaya preview selalu sama persis.
 *
 * Susunan isi postingan:
 *   caption → gambar (opsional) → produk terkait (opsional) → polling (opsional) → CTA
 * Produk terkait tampil besar bila postingan tanpa gambar, dan ringkas (satu
 * baris) bila ada gambar, supaya gambar tetap jadi fokus.
 */

export function PostHeader({ business, category, time }: { business: Business; category: Category; time: string }) {
  return (
    <div className={styles.head} style={{ "--c": `var(--${category.color})` } as React.CSSProperties}>
      {/* Logo lebih besar + label kode stan menumpang di tengah bawahnya. */}
      <Link href={`/bisnis/${business.slug}`} className={styles.avatarWrap} aria-hidden="true" tabIndex={-1}>
        <span className={styles.avatar}>
          {business.logoUrl ? (
            // eslint-disable-next-line @next/next/no-img-element -- data URL lokal di mode demo
            <img src={business.logoUrl} alt="" />
          ) : (
            business.name.slice(0, 2).toUpperCase()
          )}
        </span>
        {business.standCode ? (
          <span className={`${styles.standTag} ${productStyles.tagOnLogo} num`}>
            {/* Gaya label kategori (stiker), tanpa ikon. */}
            <StickerTag color={category.color}>{business.standCode}</StickerTag>
          </span>
        ) : null}
      </Link>
      <span className={styles.who}>
        <Link href={`/bisnis/${business.slug}`}>
          <b>{business.name}</b>
        </Link>
        <small>{time}</small>
      </span>
      {/* Label kategori di pojok kanan, sejajar tengah dengan logo. */}
      <span className={cx(styles.headTag, productStyles.tagRow)}>
        <StickerTag color={category.color} icon={categoryIcon(category.slug)} iconSize={16}>
          {category.name}
        </StickerTag>
      </span>
    </div>
  );
}

export function PostImage({ src }: { src: string }) {
  const ref = useRef<HTMLDialogElement>(null);
  const [open, setOpen] = useState(false);

  useEffect(() => {
    const dialog = ref.current;
    if (!dialog) return;
    if (open && !dialog.open) dialog.showModal();
    if (!open && dialog.open) dialog.close();
  }, [open]);

  return (
    <>
      {/* Pratinjau bisa terpotong tingginya: ketuk untuk melihat gambar utuh. */}
      <button type="button" className={styles.image} onClick={() => setOpen(true)} aria-label="Lihat gambar penuh">
        <img src={src} alt="" />
      </button>
      <dialog ref={ref} className={styles.lightbox} aria-label="Gambar postingan" onClose={() => setOpen(false)} onClick={() => setOpen(false)}>
        {open ? (
          <>
            <button type="button" className={styles.lightboxClose} onClick={() => setOpen(false)} aria-label="Tutup">
              <Icon name="x" />
            </button>
            <img src={src} alt="" />
          </>
        ) : null}
      </dialog>
    </>
  );
}

/** Produk terkait. `upvote` diisi tombol aktif (beranda) atau tiruan (preview). */
export function PostProduct({
  product,
  category,
  popular,
  compact,
  shortBadge,
  upvote,
  onOpen,
}: {
  product: Product;
  category: Category;
  popular: { label: string; rank: number } | null;
  compact: boolean;
  /** Preview penjual (kolom sempit): badge ikon + #N. Postingan asli: label lengkap. */
  shortBadge: boolean;
  upvote: React.ReactNode;
  onOpen?: () => void;
}) {
  // Desktop: label lengkap di gambar (gambar besar) atau di atas nama (mode ringkas).
  // HP: selalu ikon + #N di gambar; upvote turun ke bawah harga (lihat feed.module.css).
  const badgeOnImage = shortBadge || !compact;
  const Open = onOpen ? "button" : "div";
  const open = onOpen ? { type: "button" as const, onClick: onOpen } : {};
  return (
    <div className={cx(styles.product, compact && styles.productCompact)}>
      <Open {...open} className={styles.productImage} aria-label={onOpen ? `Lihat ${product.name}` : undefined}>
        <ProductVisual name={product.name} color={category.color} src={product.imageUrl}>
          {popular ? (
            <span className={cx(productStyles.popTag, !badgeOnImage && styles.hideDesktop)}>
              {shortBadge ? (
                <PopularBadge badge={popular} short />
              ) : (
                <>
                  <span className={styles.onlyMobile}>
                    <PopularBadge badge={popular} short />
                  </span>
                  {badgeOnImage ? (
                    <span className={styles.onlyDesktop}>
                      <PopularBadge badge={popular} />
                    </span>
                  ) : null}
                </>
              )}
            </span>
          ) : null}
        </ProductVisual>
      </Open>
      <span className={styles.productBody}>
        {popular && !badgeOnImage ? (
          <span className={cx(styles.onlyDesktop, styles.productTag, productStyles.rankTag)}>
            <StickerTag color="orange" icon="trophy" iconSize={14} title={`${popular.label} #${popular.rank}`}>
              <span className={styles.rankLabel}>{popular.label} </span>#{popular.rank}
            </StickerTag>
          </span>
        ) : null}
        <span className={styles.productMain}>
          <Open {...open} className={styles.productName}>
            {product.name}
          </Open>
          {product.demoUrl ? (
            <span className={styles.price}>Demo web</span>
          ) : (
            <span className={cx(styles.price, "num")}>{formatRupiah(product.price)}</span>
          )}
        </span>
      </span>
      <span className={styles.productUpvote}>{upvote}</span>
    </div>
  );
}

/** Upvote tiruan untuk preview (tidak bisa diklik). */
export function StaticUpvote({ count }: { count: number }) {
  return (
    <span className={cx(ui.btn, styles.static)}>
      <Icon name="up" size={14} />
      <span className="num">{formatNumber(count)}</span>
    </span>
  );
}

/**
 * CTA postingan: Detail bisnis, wishlist (bila ada produk terkait), lokasi, bagikan.
 * Postingan sendiri tidak punya upvote; upvote ada di kartu produk terkait.
 */
export function PostActions({
  business,
  product,
  interactive,
  wish,
  extra,
}: {
  business: Business;
  product?: Product;
  interactive: boolean;
  /** Tombol tambahan paling kanan (mis. Hapus di area penjual). */
  extra?: React.ReactNode;
  /** Tombol wishlist aktif (diisi halaman pengunjung, mis. <WishButton product={...} />). */
  wish?: React.ReactNode;
}) {
  const toast = useToast();
  const share = () =>
    shareBusiness({
      slug: business.slug,
      title: business.name,
      source: "postingan",
      onCopied: () => toast("Tautan disalin", "copy"),
    });
  const icon = cx(ui.btn, styles.iconBtn);
  return (
    <div className={styles.actions}>
      {interactive ? (
        <Link href={`/bisnis/${business.slug}`} className={cx(productStyles.cta, styles.grow)}>
          <Icon name="store" size={14} />
          Detail bisnis
        </Link>
      ) : (
        <span className={cx(productStyles.cta, styles.grow, styles.static)}>
          <Icon name="store" size={14} />
          Detail bisnis
        </span>
      )}
      {/* Tombol wishlist (hati) sengaja tidak ditampilkan di postingan. */}
      {interactive ? (
        <Link href={`/peta?stan=${business.standCode}&batch=${business.batch}`} className={icon} aria-label="Lihat di peta" title="Lihat di peta">
          <Icon name="map" size={15} />
        </Link>
      ) : (
        <span className={cx(icon, styles.static)} aria-label="Lihat di peta">
          <Icon name="map" size={15} />
        </span>
      )}
      <button type="button" className={icon} onClick={share} aria-label="Salin tautan" title="Salin tautan">
        <Icon name="link" size={15} />
      </button>
      {extra}
    </div>
  );
}

/** Warna batang polling per urutan pilihan. */
export const POLL_COLORS = ["blue", "purple", "pink", "orange"];

/**
 * Caption postingan: maksimal 2 baris. Bila lebih panjang, baris kedua diakhiri
 * "… baca selengkapnya" (biru) yang membuka seluruh teks.
 */
export function PostCaption({ text, placeholder = false }: { text: string; placeholder?: boolean }) {
  const ref = useRef<HTMLParagraphElement>(null);
  const [open, setOpen] = useState(false);
  const [long, setLong] = useState(false);

  useLayoutEffect(() => {
    const el = ref.current;
    if (!el || open) return;
    const check = () => setLong(el.scrollHeight > el.clientHeight + 1);
    check();
    const ro = new ResizeObserver(check);
    ro.observe(el);
    return () => ro.disconnect();
  }, [text, open]);

  return (
    <div className={styles.captionWrap}>
      <p
        ref={ref}
        className={cx(styles.caption, !open && styles.captionClamp)}
        style={placeholder ? { color: "var(--faint)" } : undefined}
      >
        {text}
      </p>
      {long && !open ? (
        <button type="button" className={styles.captionMore} onClick={() => setOpen(true)}>
          … <span>baca selengkapnya</span>
        </button>
      ) : null}
    </div>
  );
}
