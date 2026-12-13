import { Link } from "@inertiajs/react";
import { standStatusLabel } from "@/components/business/StatusPill";
import { UpvoteButton } from "@/components/product/ProductButtons";
import { useProductSheet } from "@/components/product/ProductSheet";
import { EmptyCard } from "@/components/product/EmptyCard";
import { ProductVisual } from "@/components/product/ProductVisual";
import { StickerTag } from "@/components/product/StickerTag";
import productStyles from "@/components/product/product.module.css";
import type { ProductView } from "@/components/product/types";
import { cx } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { formatNumber } from "@/lib/format";
import { formatDate } from "@/lib/time";
import type { Business, Category } from "@/lib/types";
import styles from "./ranking.module.css";

export type Board = "popular" | "crowded";

/** Papan dari server (VisitorRanking::boards): hanya id + angka agregat, tanpa identitas pengunjung. */
export type RankingData = {
  popular: { productId: string; votes: number }[];
  crowded: { business: Business; checkins: number }[];
};

/**
 * Dua papan terpisah sesuai PRD:
 * - Popular Today: upvote produk yang masuk hari ini.
 * - Stand Populer: check-in unik per stan hari ini.
 */
export function RankingList({
  board,
  ranking,
  products,
  categories,
  live,
  startsOn,
  categoryId = null,
  compact = false,
}: {
  board: Board;
  ranking: RankingData;
  products: ProductView[];
  categories: Category[];
  live: boolean;
  startsOn: string;
  /** Filter kategori aktif (halaman Ranking); teks & tautan kosong menyesuaikan. */
  categoryId?: number | null;
  compact?: boolean;
}) {
  const openProduct = useProductSheet();
  const category = categoryId === null ? null : categories.find((c) => c.id === categoryId);

  if (board === "popular") {
    const byId = new Map(products.map((p) => [p.id, p]));
    const rows = ranking.popular.flatMap((r) => {
      const product = byId.get(r.productId);
      return product ? [{ product, votes: r.votes }] : [];
    });
    if (!rows.length) {
      return (
        <EmptyCard
          art="podium"
          title={category ? `Belum ada upvote untuk ${category.name} hari ini` : "Belum ada upvote hari ini"}
          primary={{
            label: "Upvote produk favoritmu",
            icon: "up",
            href: category ? `/jelajahi?kategori=${category.id}` : "/jelajahi",
          }}
        >
          {category ? `Jadilah yang pertama di kategori ${category.name}!` : "Jadilah yang pertama!"} Upvote produk favoritmu agar naik ke
          papan ini.
        </EmptyCard>
      );
    }
    return (
      <ol className={styles.list}>
        {rows.map(({ product, votes }, i) => (
          <li key={product.id} className={styles.row}>
            <RankTag rank={i + 1} />
            <button type="button" className={styles.mid} onClick={() => openProduct(product.id)}>
              <span className={styles.thumb}>
                <ProductVisual name={product.name} color={product.category.color} size="sm" src={product.imageUrl} />
                {/* Logo brand kotak berbingkai putih menumpang di pojok kanan bawah foto. */}
                <span className={styles.thumbLogo}>
                  {product.business.logoUrl ? (
                    <img src={product.business.logoUrl} alt="" />
                  ) : (
                    product.business.name.slice(0, 1).toUpperCase()
                  )}
                </span>
              </span>
              <span>
                <b>{product.name}</b>
                <small>
                  {product.business.name}
                  {product.business.standCode ? ` – Stan ${product.business.standCode}` : ""}
                </small>
              </span>
            </button>
            <UpvoteButton product={product} count={votes} outline />
          </li>
        ))}
      </ol>
    );
  }

  // Stand Populer dihitung dari check-in hari acara; sebelum acara belum ada datanya.
  if (!live) {
    return (
      <EmptyCard
        art="standSoon"
        title="Stand Populer muncul saat acara dimulai"
        primary={{ label: "Lihat peta stan", icon: "map", href: "/peta" }}
      >
        Dihitung dari check-in QR mulai {formatDate(startsOn)}. Sementara itu, cek Popular Today.
      </EmptyCard>
    );
  }

  if (!ranking.crowded.length) {
    return (
      <EmptyCard
        art="checkin"
        title={category ? `Belum ada check-in di stan ${category.name} hari ini` : "Belum ada check-in hari ini"}
        primary={{ label: "Pindai QR stan", icon: "scan", href: "/pindai" }}
        secondary={{ label: "Lihat peta", icon: "map", href: "/peta" }}
      >
        Datangi stan dan pindai QR check-in. Stan paling ramai hari ini tampil di sini.
      </EmptyCard>
    );
  }

  const colorOf = (id: number) => categories.find((c) => c.id === id)?.color ?? "teal";
  return (
    <ol className={styles.list}>
      {ranking.crowded.map(({ business, checkins }, i) => (
        <li key={business.id} className={styles.row}>
          <RankTag rank={i + 1} />
          <Link href={`/bisnis/${business.slug}`} className={styles.mid}>
            <span
              className={cx(styles.code, business.logoUrl && styles.codeLogo)}
              style={{ "--c": `var(--${colorOf(business.categoryId)})` } as React.CSSProperties}
            >
              {business.logoUrl ? <img src={business.logoUrl} alt="" /> : business.standCode}
            </span>
            <span>
              <b>{business.name}</b>
              <small>{standStatusLabel[business.standStatus].label}</small>
            </span>
          </Link>
          <span className={styles.checkins} title={`${formatNumber(checkins)} check-in hari ini`}>
            <Icon name="scan" size={14} />
            <b className="num">{formatNumber(checkins)}</b>
          </span>
        </li>
      ))}
    </ol>
  );
}

/** Label peringkat (piala + #N), gaya sama dengan label populer di kartu produk. */
function RankTag({ rank }: { rank: number }) {
  return (
    <span className={`${styles.n} ${productStyles.rankTag}`}>
      <StickerTag color="orange" icon="trophy" iconSize={14} title={`Peringkat ${rank}`}>
        #{rank}
      </StickerTag>
    </span>
  );
}
