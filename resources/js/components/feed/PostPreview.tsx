import { ui } from "@/components/ui/Controls";
import type { Business, Category, Product } from "@/lib/types";
import styles from "./feed.module.css";
import { PostActions, PostCaption, PostHeader, PostImage, PostProduct, StaticUpvote } from "./PostParts";

/**
 * Postingan versi statis untuk preview di area penjual. Memakai bagian yang
 * sama dengan PostCard di beranda, tapi tombol upvote/wishlist/peta tiruan.
 */
export function PostPreview({
  business,
  category,
  caption,
  imageUrl,
  product,
  upvotes = 0,
  pollQuestion,
  pollOptions,
  time = "baru saja",
  votes = 0,
  extraAction,
}: {
  business: Business;
  category: Category;
  caption: string;
  imageUrl: string | null;
  product?: Product;
  upvotes?: number;
  pollQuestion?: string;
  pollOptions?: string[];
  time?: string;
  votes?: number;
  /** Tombol tambahan di ujung kanan baris CTA. */
  extraAction?: React.ReactNode;
}) {
  const options = (pollOptions ?? []).filter((o) => o.trim());
  return (
    <article className={styles.post} aria-label="Preview postingan">
      <PostHeader business={business} category={category} time={time} />
      <PostCaption text={caption || "Caption akan tampil di sini."} placeholder={!caption} />
      {imageUrl ? <PostImage src={imageUrl} /> : null}
      {product ? (
        <PostProduct
          product={product}
          category={category}
          popular={null}
          compact
          shortBadge
          upvote={<StaticUpvote count={upvotes} />}
        />
      ) : null}
      {pollQuestion?.trim() ? (
        <div className={styles.poll}>
          <b className={styles.pollQ}>{pollQuestion}</b>
          {options.map((o, i) => (
            <span key={i} className={styles.pollOption}>
              {o}
            </span>
          ))}
          <small className={ui.note}>{votes} suara</small>
        </div>
      ) : null}
      <PostActions business={business} product={product} interactive={false} extra={extraAction} />
    </article>
  );
}
