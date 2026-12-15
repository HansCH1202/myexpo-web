import { EmptyCard } from "@/components/product/EmptyCard";
import { VoucherCarousel } from "@/components/voucher/VoucherCarousel";
import type { VoucherView } from "@/components/voucher/types";
import { Head, Link } from "@inertiajs/react";
import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { PostCard, PostGrid } from "@/components/feed/PostCard";
import type { PostView } from "@/components/feed/types";
import { PassportCard, type EventView, type PassportData } from "@/components/passport/PassportCard";
import { categoryIcon } from "@/components/product/categoryIcon";
import { ProductCard } from "@/components/product/ProductCard";
import productStyles from "@/components/product/product.module.css";
import { useProductSheet } from "@/components/product/ProductSheet";
import type { ProductView } from "@/components/product/types";
import { ProductVisual } from "@/components/product/ProductVisual";
import { StickerTag } from "@/components/product/StickerTag";
import { RankingList, type Board, type RankingData } from "@/components/ranking/RankingList";
import { Tabs, ui, cx } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { formatRupiah } from "@/lib/format";
import { formatDate } from "@/lib/time";
import type { Category } from "@/lib/types";
import styles from "./beranda.module.css";

type Props = {
  event: EventView;
  categories: Category[];
  passport: PassportData;
  posts: PostView[];
  products: ProductView[];
  ranking: RankingData;
  /** Id produk untuk tumpukan kartu banner (maks. 3, urutan = depan ke belakang). */
  featured: string[];
  claimable: number;
  vouchers: VoucherView[];
  stats: { products: number; businesses: number };
  /** Maks. 3 logo bisnis per kartu pintasan. */
  logos: { vouchers: BrandLogo[]; businesses: BrandLogo[] };
};

export default function Beranda({ event, categories, passport, posts, products, ranking, featured: featuredIds, claimable, vouchers, stats, logos }: Props) {
  const [board, setBoard] = useState<Board>("popular");
  const day = event.day;
  const total = event.length;
  const daysLeft = Math.round((Date.parse(event.startsOn) - Date.parse(event.today)) / 86_400_000);
  const productById = new Map(products.map((p) => [p.id, p]));
  const openProduct = useProductSheet();
  // Kartu di banner: produk teratas Popular Today, lalu produk dari pembaruan bisnis (maks. 3).
  // Kartu banner hanya pajangan (inert): tombol Upvote & wishlist tampil netral, tidak menyala
  // walau pengunjung sudah upvote/simpan produknya.
  const featuredList = featuredIds
    .map((id) => productById.get(id))
    .filter((p): p is ProductView => !!p)
    .map((p) => ({ ...p, upvoted: false, wished: false }));

  // Judul & subjudul banner mengikuti fase acara.
  const [headline, lead] =
    day !== null
      ? [
          day === 1
            ? "Expo resmi dibuka! Yuk, mulai keliling stan."
            : day === total
              ? "Hari terakhir! Saatnya mampir ke stan incaranmu."
              : `Hari ke-${day}, masih banyak stan yang menunggu.`,
          "Klaim voucher sebelum kuotanya habis dan kumpulkan stamp Passport di setiap stan.",
        ]
      : daysLeft > 0
        ? [
            daysLeft === 1
              ? "Besok kita mulai! Sudah tahu mau mampir ke mana?"
              : `MyExpo dibuka ${daysLeft} hari lagi. Intip dulu, belanja nanti.`,
            "Simpan produk favorit ke wishlist dan pantau vouchernya. Saat hari-H, kamu tinggal datang ke stan.",
          ]
        : [
            "Sampai jumpa di MyExpo berikutnya!",
            "Terima kasih sudah mendukung usaha mahasiswa FEB. Produk favoritmu tetap bisa dilihat di sini.",
          ];

  return (
    <>
      <Head title="Beranda" />
      <div className={styles.top}>
        <section className={styles.banner}>
          <div className={styles.bannerText}>
            {/* Label tanggal (stiker biru) + label hari: "Hari ke-N" dengan titik berkedip saat acara,
                hitung mundur "H-N" sebelum acara. */}
            <span className={styles.badgeWrap}>
              <StickerTag color="blue" icon="cal" iconSize={16}>
                {dateRange(event.startsOn, event.endsOn)}
              </StickerTag>
              {day !== null || daysLeft > 0 ? (
                <span
                  className={productStyles.stag}
                  style={{ "--c": day !== null ? "var(--green)" : "var(--orange)" } as React.CSSProperties}
                >
                  <span className={cx(styles.liveDot, day !== null && styles.liveDotOn)} aria-hidden="true" />
                  <span className={productStyles.stagText}>
                    {day !== null ? `Hari ke-${day} dari ${total}` : `H-${daysLeft}`}
                  </span>
                </span>
              ) : null}
            </span>
            <h1>{headline}</h1>
            <p>{lead}</p>
            <div className={styles.actions}>
              <Link href="/jelajahi" className={styles.cta}>
                <Icon name="compass" size={14} />
                Jelajahi produk
              </Link>
              <Link href="/peta" className={styles.ctaGhost}>
                <Icon name="map" size={14} />
                Peta stan
              </Link>
            </div>
          </div>
          {featuredList.length ? <BannerVisual products={featuredList} /> : null}
        </section>
        <PassportCard passport={passport} event={event} />
      </div>

      <div className={styles.shorts}>
        <Link href="/aktivitas" className={styles.short}>
          <span className={styles.shortIc} style={{ "--c": "var(--orange)" } as React.CSSProperties}>
            <Icon name="ticket" size={24} />
          </span>
          <span>
            <b>Voucher Drop</b>
            <small>
              <span className="num">{claimable}</span> voucher bisa diklaim
            </small>
          </span>
          <LogoStack logos={logos.vouchers} />
          <Chevron />
        </Link>
        <Link href="/jelajahi" className={styles.short}>
          <span className={styles.shortIc} style={{ "--c": "var(--blue)" } as React.CSSProperties}>
            <Icon name="compass" size={24} />
          </span>
          <span>
            <b>Jelajahi produk</b>
            <small>
              {stats.products} produk dari {stats.businesses} stan
            </small>
          </span>
          <LogoStack logos={logos.businesses} />
          <Chevron />
        </Link>
      </div>

      {vouchers.length ? (
        <>
          <Divider />
          <section className={styles.section}>
            <VoucherCarousel vouchers={vouchers} />
          </section>
        </>
      ) : null}

      <Divider />

      <section className={styles.section}>
        {/* Judul + chevron "lihat semua" di kiri, pilihan papan ranking sejajar di pojok kanan. */}
        <div className={ui.secH}>
          <h2 className={styles.secTitle}>Ranking Hari Ini</h2>
          <Link href="/ranking" className={styles.seeAll} aria-label="Lihat semua ranking">
            <Chevron className={styles.seeAllIc} />
          </Link>
          <Tabs
            label="Pilih papan ranking"
            fillMobile
            value={board}
            onChange={setBoard}
            options={[
              { value: "popular", label: "Popular Today" },
              { value: "crowded", label: "Stand Populer" },
            ]}
          />
        </div>
        <RankingList
          board={board}
          ranking={ranking}
          products={products}
          categories={categories}
          live={day !== null}
          startsOn={event.startsOn}
          compact
        />
      </section>

      <Divider />

      <section className={styles.section}>
        <div className={ui.secH}>
          <h2 className={styles.secTitle}>Pembaruan Bisnis</h2>
        </div>
        {posts.length ? (
          <PostGrid>
            {posts.map((p) => (
              <PostCard key={p.id} post={p} product={p.productId ? productById.get(p.productId) : undefined} />
            ))}
          </PostGrid>
        ) : (
          <EmptyCard compact art="news" title="Belum ada pembaruan dari stan">
            Kabar terbaru, promo, dan foto dari stan peserta akan muncul di sini.
          </EmptyCard>
        )}
      </section>
    </>
  );
}

/** Rentang tanggal ringkas: "14–17 Desember 2026" bila bulan & tahun sama, selain itu lengkap. */
function dateRange(start: string, end: string): string {
  if (start.slice(0, 7) === end.slice(0, 7)) {
    return `${Number(start.slice(8, 10))}–${formatDate(end)}`;
  }
  return `${formatDate(start)} – ${formatDate(end)}`;
}

/** Lebar asli kartu produk (seperti di Jelajahi) sebelum diperkecil. */
const CARD_WIDTH = 280;
/** Tinggi asli kartu produk (±) dan tinggi maksimal kartu tengah di banner. */
const CARD_HEIGHT = 390;
const MAX_HEIGHT = 270;
/** Kartu samping = 80% kartu tengah, berjarak GAP px (ukuran asli) dari kartu tengah. */
const SIDE_SCALE = 0.78;
const GAP = 14;
/** HP: kartu samping lebih jauh dari kartu tengah. */
const GAP_NARROW = 16;
/** HP: kartu tengah boleh lebih tinggi & kartu samping lebih besar agar tetap terbaca. */
const MAX_HEIGHT_NARROW = 340;
const SIDE_SCALE_NARROW = 0.88;
/** Bingkai lebih sempit dari ini (HP): kartu samping dibiarkan terpotong tepi bingkai. */
const NARROW = 400;

/**
 * Tiga kartu produk Jelajahi berjajar di banner: produk utama di tengah dan di depan, dua
 * lainnya di kiri-kanan lebih kecil. Desainnya sama persis dengan kartu Jelajahi; seluruh
 * kartu diperkecil proporsional (CSS zoom) supaya ketiganya muat utuh di bingkai banner.
 */
/**
 * Bingkai kartu banner. Di layar sentuh bisa digeser: geser ke kiri → kartu kanan pindah ke
 * tengah (dan membesar), kartu tengah ke kiri, kartu kiri memutar ke kanan; geser ke kanan
 * sebaliknya. Kartunya tetap pajangan (inert): gesekan ditangkap oleh pembungkus luar.
 */
function BannerVisual({ products }: { products: ProductView[] }) {
  const [start, setStart] = useState(0);
  const touch = useRef<{ x: number; y: number } | null>(null);
  const n = products.length;
  const at = (k: number) => products[((start + k) % n + n) % n];
  const main = at(0);
  const left = n > 1 ? at(1) : undefined;
  const right = n > 2 ? at(2) : undefined;

  const shift = (dir: "next" | "prev") => {
    if (n < 2) return;
    // next: kartu kanan (start+2) jadi tengah; prev: kartu kiri (start+1) jadi tengah.
    setStart((s) => s + (dir === "next" ? (n > 2 ? 2 : 1) : 1));
  };

  return (
    <div
      className={cx(styles.visual, n > 1 && styles.swipeable)}
      onTouchStart={(e) => {
        const p = e.touches[0];
        touch.current = { x: p.clientX, y: p.clientY };
      }}
      onTouchEnd={(e) => {
        const from = touch.current;
        touch.current = null;
        if (!from) return;
        const p = e.changedTouches[0];
        const dx = p.clientX - from.x;
        const dy = p.clientY - from.y;
        // Hanya gesekan mendatar yang jelas (bukan menggulir halaman).
        if (Math.abs(dx) < 40 || Math.abs(dx) < Math.abs(dy) * 1.2) return;
        shift(dx < 0 ? "next" : "prev");
      }}
    >
      {/* Kartu banner hanya pajangan: tidak bisa diklik/difokus (inert), tidak dibacakan pembaca layar. */}
      <div className={styles.frame} inert aria-hidden="true">
        <BannerCards main={main} left={left} right={right} />
      </div>
    </div>
  );
}

type SlotPos = "left" | "main" | "right";

function BannerCards({ main, left, right }: { main: ProductView; left?: ProductView; right?: ProductView }) {
  const ref = useRef<HTMLDivElement>(null);
  const slotEls = useRef(new Map<string, HTMLDivElement>());
  const last = useRef(new Map<string, { pos: SlotPos; rect: DOMRect }>());
  const [zoom, setZoom] = useState(0.8);
  const [gap, setGap] = useState(GAP);
  const [side, setSide] = useState(SIDE_SCALE);

  useEffect(() => {
    const el = ref.current;
    if (!el) return;
    const observer = new ResizeObserver(([entry]) => {
      const width = entry.contentRect.width;
      const byHeight = MAX_HEIGHT / CARD_HEIGHT;
      // HP (bingkai sempit): kartu tengah ±52% lebar bingkai; kartu samping boleh terpotong tepi.
      if (width < NARROW) {
        setZoom(Math.min(MAX_HEIGHT_NARROW / CARD_HEIGHT, (width * 0.6) / CARD_WIDTH));
        setGap(GAP_NARROW);
        setSide(SIDE_SCALE_NARROW);
        return;
      }
      // Lebar: ketiga kartu + jaraknya muat utuh di bingkai. Tinggi: kartu tengah maks. MAX_HEIGHT.
      setGap(GAP);
      setSide(SIDE_SCALE);
      const total = CARD_WIDTH + 2 * (CARD_WIDTH + GAP) * SIDE_SCALE;
      setZoom(Math.min(1, width / total, byHeight));
    });
    observer.observe(el);
    return () => observer.disconnect();
  }, []);

  const slots = (
    [
      { product: left, pos: "left" },
      { product: main, pos: "main" },
      { product: right, pos: "right" },
    ] as { product?: ProductView; pos: SlotPos }[]
  )
    .filter((s): s is { product: ProductView; pos: SlotPos } => !!s.product)
    // Urutan DOM tetap (per id) supaya tiap kartu adalah elemen yang sama walau posisinya berganti.
    .sort((a, b) => a.product.id.localeCompare(b.product.id));

  // Setelah digeser: kartu meluncur dari posisi & ukuran lamanya ke posisi & ukuran barunya
  // (FLIP). Kartu yang masuk ke tengah membesar, yang keluar dari tengah mengecil.
  useLayoutEffect(() => {
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    const els = slots
      .map(({ product }) => slotEls.current.get(product.id))
      .filter((el): el is HTMLDivElement => !!el);

    // Tinggi kartu ditentukan posisinya, bukan isinya: semua kartu disamakan dengan kartu
    // yang isinya paling tinggi (mis. yang punya deskripsi), hanya foto yang beda per posisi
    // (tengah lebih pipih). Jadi kartu yang pindah ke tengah selalu setinggi kartu tengah.
    let chrome = 0;
    const photos = new Map<HTMLDivElement, number>();
    for (const el of els) {
      el.style.transition = "none";
      el.style.transform = "";
      const article = el.firstElementChild as HTMLElement | null;
      const photo = article?.querySelector<HTMLElement>('div[aria-hidden="true"]');
      if (!article || !photo) continue;
      article.style.minHeight = "";
      const z = el.getBoundingClientRect().width / CARD_WIDTH || 1;
      const photoH = photo.getBoundingClientRect().height / z;
      photos.set(el, photoH);
      chrome = Math.max(chrome, article.getBoundingClientRect().height / z - photoH);
    }
    for (const [el, photoH] of photos) {
      (el.firstElementChild as HTMLElement).style.minHeight = `${Math.ceil(chrome + photoH)}px`;
    }

    const next = new Map<string, { pos: SlotPos; rect: DOMRect }>();
    for (const { product, pos } of slots) {
      const el = slotEls.current.get(product.id);
      if (!el) continue;
      const rect = el.getBoundingClientRect();
      next.set(product.id, { pos, rect });
      const before = last.current.get(product.id);
      if (reduce || !before || before.pos === pos || !rect.width) continue;
      // Panjang di transform ikut diperbesar zoom elemen; bagi dengan zoom efektifnya.
      const z = rect.width / CARD_WIDTH;
      const dx = (before.rect.left + before.rect.width / 2 - (rect.left + rect.width / 2)) / z;
      const dy = (before.rect.top + before.rect.height / 2 - (rect.top + rect.height / 2)) / z;
      el.style.transform = `translate(${dx}px, ${dy}px) scale(${before.rect.width / rect.width})`;
      void el.offsetWidth;
      el.style.transition = "transform 380ms cubic-bezier(0.2, 0.8, 0.2, 1)";
      el.style.transform = "";
    }
    last.current = next;
  });

  return (
    <div
      ref={ref}
      className={styles.cards}
      style={{ "--z": zoom, "--card-w": `${CARD_WIDTH}px`, "--side": side, "--gap": `${gap}px` } as React.CSSProperties}
    >
      {slots.map(({ product, pos }) => (
        <div
          key={product.id}
          ref={(el) => {
            if (el) slotEls.current.set(product.id, el);
            else slotEls.current.delete(product.id);
          }}
          className={cx(
            styles.cardSlot,
            pos === "main" ? styles.cardMain : styles.cardSide,
            pos === "left" && styles.cardLeft,
            pos === "right" && styles.cardRight,
          )}
        >
          <ProductCard product={product} inline />
        </div>
      ))}
    </div>
  );
}

type BrandLogo = { name: string; logoUrl: string | null };

/** Tumpukan logo bisnis kotak yang saling menumpuk (inisial bila belum ada logo). */
function LogoStack({ logos }: { logos: BrandLogo[] }) {
  if (logos.length === 0) return null;
  return (
    <span className={styles.logoStack} aria-hidden="true">
      {logos.map((logo) => (
        <span key={logo.name} className={styles.logoDot}>
          {logo.logoUrl ? <img src={logo.logoUrl} alt="" /> : logo.name.slice(0, 1).toUpperCase()}
        </span>
      ))}
    </span>
  );
}

/** Pemisah hias antar-bagian: garis – belah ketupat kecil, besar, kecil – garis. */
function Divider() {
  return (
    <div className={styles.divider} aria-hidden="true">
      <svg width="44" height="12" viewBox="0 0 44 12">
        <path d="M5 3.5l2.5 2.5L5 8.5 2.5 6zM22 1l5 5-5 5-5-5zM39 3.5l2.5 2.5L39 8.5 36.5 6z" fill="currentColor" />
      </svg>
    </div>
  );
}

/** Chevron kanan (set ikon bersama belum punya chevron). */
function Chevron({ className = styles.chevron }: { className?: string }) {
  return (
    <svg className={className} width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">
      <path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}
