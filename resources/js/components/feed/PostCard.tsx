import { Children, useId, useSyncExternalStore } from "react";
import { UpvoteButton } from "@/components/product/ProductButtons";
import { useProductSheet } from "@/components/product/ProductSheet";
import type { ProductView } from "@/components/product/types";
import { useVisitorAction } from "@/components/product/useVisitorAction";
import { cx, ui } from "@/components/ui/Controls";
import { formatNumber } from "@/lib/format";
import { formatTime } from "@/lib/time";
import styles from "./feed.module.css";
import { PostActions, PostCaption, PostHeader, PostImage, PostProduct } from "./PostParts";
import type { PostView } from "./types";
import { site } from "@/config/site";

/** Tanggal & jam postingan (WIB), mis. "14 Desember 2026 — 10.30". */
function formatPostTime(date: string): string {
  const d = new Date(date);
  const day = new Intl.DateTimeFormat(site.locale, {
    timeZone: site.timeZone,
    day: "numeric",
    month: "long",
    year: "numeric",
  }).format(d);
  return `${day} — ${formatTime(d)}`;
}

/**
 * Satu postingan bisnis. Format gabungan: caption + gambar (opsional) + produk
 * terkait (opsional) + polling (opsional), maksimal 3 postingan per hari.
 */
export function PostCard({
  post,
  product,
}: {
  post: PostView;
  /** Produk terkait (dari prop halaman `products`). */
  product?: ProductView;
}) {
  const openProduct = useProductSheet();

  return (
    <article className={styles.post}>
      <PostHeader business={post.business} category={post.category} time={formatPostTime(post.createdAt)} />
      <PostCaption text={post.caption} />
      {post.imageUrl ? <PostImage src={post.imageUrl} /> : null}
      {product ? (
        <PostProduct
          product={product}
          category={product.category}
          popular={product.popular}
          compact
          shortBadge={false}
          upvote={<UpvoteButton product={product} outline />}
          onOpen={() => openProduct(product.id)}
        />
      ) : null}
      {post.poll ? <Poll postId={post.id} poll={post.poll} /> : null}
      <PostActions business={post.business} product={product} interactive />
    </article>
  );
}

const WIDE_QUERY = "(min-width: 768px)";

function subscribeWide(onChange: () => void): () => void {
  const mq = window.matchMedia(WIDE_QUERY);
  mq.addEventListener("change", onChange);
  return () => mq.removeEventListener("change", onChange);
}

/**
 * Daftar postingan: di layar lebar 2 kolom yang berdiri sendiri (postingan dibagi
 * bergantian kiri-kanan), jadi jarak ke bawah tiap kolom tetap 20px dan tidak
 * mengikuti tinggi postingan di kolom sebelah. Di HP satu kolom sesuai urutan.
 */
export function PostGrid({ children }: { children: React.ReactNode }) {
  const wide = useSyncExternalStore(
    subscribeWide,
    () => window.matchMedia(WIDE_QUERY).matches,
    () => false,
  );
  const items = Children.toArray(children);

  if (!wide) {
    return <div className={styles.postGrid}>{items}</div>;
  }

  return (
    <div className={styles.postGrid}>
      {[0, 1].map((col) => (
        <div key={col} className={styles.postCol}>
          {items.filter((_, i) => i % 2 === col)}
        </div>
      ))}
    </div>
  );
}

function Poll({ postId, poll }: { postId: string; poll: NonNullable<PostView["poll"]> }) {
  const { run, busy } = useVisitorAction();
  const voted = poll.mine !== null;
  const questionId = useId();

  return (
    // Judul memakai <p>, bukan <legend>: di Safari legend panjang menimpa garis kotak.
    <fieldset className={styles.poll} aria-labelledby={questionId}>
      <p id={questionId} className={styles.pollQ}>
        {poll.question}
      </p>
      {poll.options.map((option) => {
        const pct = poll.total > 0 ? Math.round((option.votes / poll.total) * 100) : 0;
        const chosen = poll.mine === option.id;
        return voted ? (
          <button
            key={option.id}
            type="button"
            className={cx(styles.pollRow, chosen && styles.pollMine)}
            style={{ "--c": "var(--blue)" } as React.CSSProperties}
            aria-pressed={chosen}
            aria-label={chosen ? `${option.label} (pilihanmu)` : `Ganti pilihan ke ${option.label}`}
            disabled={busy}
            onClick={chosen ? undefined : () => run("post", `/polling/${postId}`, { option_id: option.id })}
          >
            <div>
              <span>{option.label}</span>
              <b className="num">{pct}%</b>
            </div>
            <div className={styles.pollBar}>
              <span style={{ width: `${pct}%` }} />
            </div>
          </button>
        ) : (
          <button
            key={option.id}
            type="button"
            className={styles.pollOption}
            disabled={busy}
            onClick={() => run("post", `/polling/${postId}`, { option_id: option.id })}
          >
            {option.label}
          </button>
        );
      })}
      <small className={ui.note}>{formatNumber(poll.total)} suara</small>
    </fieldset>
  );
}
