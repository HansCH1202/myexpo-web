import { VoucherCarousel } from "@/components/voucher/VoucherCarousel";
import type { VoucherView } from "@/components/voucher/types";
import { Head, Link, router } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";
import { ProductGrid } from "@/components/product/ProductCard";
import type { ProductView } from "@/components/product/types";
import { PageIntro } from "@/components/ui/EmptyState";
import { EmptyCard } from "@/components/product/EmptyCard";
import introStyles from "./intro.module.css";
import { CategoryDivider } from "@/components/product/CategoryChips";
import { CategoryFilter } from "@/components/product/CategoryFilter";
import { Icon } from "@/components/ui/Icon";
import { standStatusLabel } from "@/components/business/StatusPill";
import rankingStyles from "@/components/ranking/ranking.module.css";
import type { Business, Category } from "@/lib/types";
import styles from "./jelajahi.module.css";

type Props = {
  filters: { q: string; kategori: number | null };
  categories: Category[];
  /** Brand yang cocok dengan kata kunci (kosong bila tidak mencari). */
  businesses: Business[];
  vouchers: VoucherView[];
  products: ProductView[];
  pagination: { page: number; perPage: number; total: number; lastPage: number };
};

/**
 * Pencarian berjalan di server (?q=&kategori=&halaman=); ketikan dikirim setelah jeda singkat.
 * Mengganti kata kunci atau kategori selalu kembali ke halaman 1.
 */
export default function Jelajahi({ filters, categories, businesses, vouchers, products, pagination }: Props) {
  const [query, setQuery] = useState(filters.q);
  const categoryId = filters.kategori;
  const first = useRef(true);

  const visit = (q: string, kategori: number | null) => {
    const data: Record<string, string> = {};
    if (q.trim()) data.q = q.trim();
    if (kategori !== null) data.kategori = String(kategori);
    router.get("/jelajahi", data, { preserveState: true, preserveScroll: true, replace: true });
  };

  useEffect(() => {
    if (first.current) {
      first.current = false;
      return;
    }
    const timer = setTimeout(() => visit(query, categoryId), 250);
    return () => clearTimeout(timer);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- hanya saat teks berubah
  }, [query]);

  const reset = () => {
    setQuery("");
    visit("", null);
  };

  return (
    <>
      <Head title="Jelajahi" />
      <div className={introStyles.card}>
        <PageIntro
          title="Jelajahi"
          actions={
            <label className={styles.search}>
              <Icon name="search" />
              <span className="visually-hidden">Cari produk atau brand</span>
              <input
                type="search"
                value={query}
                onChange={(e) => setQuery(e.target.value)}
                placeholder="Cari produk, brand, atau kode stan"
                autoComplete="off"
                enterKeyHint="search"
                maxLength={60}
              />
            </label>
          }
        >
          Cari produk dan brand, lalu simpan yang mau kamu datangi.
        </PageIntro>
      </div>
      {vouchers.length ? (
        <>
          <CategoryDivider className={styles.dividerTight} />
          <VoucherCarousel vouchers={vouchers} />
        </>
      ) : null}
      <CategoryDivider className={styles.dividerTight} />
      <CategoryFilter
        categories={categories}
        value={categoryId}
        onChange={(id) => visit(query, id)}
        wide={
          <>
            Ditemukan: <b className="num">{pagination.total}</b> produk
          </>
        }
        label={filters.q && pagination.total > 0 ? <>Ditemukan untuk “<b>{filters.q}</b>”</> : "Ditemukan"}
        count={
          <>
            <b className="num">{pagination.total}</b> produk
          </>
        }
      />
      {categories.find((c) => c.id === categoryId)?.slug === "demo-apps" ? (
        <p className={styles.demoNote}>
          <Icon name="info" size={18} />
          <span>
            <b>Demo Apps bisa dicoba langsung di stan.</b> Datang ke stannya saat hari acara untuk melihat dan mencoba
            demonya.
          </span>
        </p>
      ) : null}
      {businesses.length ? <BrandResults businesses={businesses} categories={categories} /> : null}
      {products.length ? (
        <>
          <ProductGrid products={products} />
          <Pager filters={filters} pagination={pagination} />
        </>
      ) : businesses.length ? null : (
        <EmptyCard
          art="search"
          title="Belum ada produk atau brand yang cocok"
          primary={{ label: "Tampilkan semua produk", icon: "compass", onClick: reset }}
        >
          Coba kata lain, misalnya “kopi” atau “totebag”, atau pilih kategori Semua.
        </EmptyCard>
      )}
    </>
  );
}

/** Brand yang cocok dengan pencarian: logo (atau kode stan), nama, stan, dan status. Dibuka: profil brand. */
function BrandResults({ businesses, categories }: { businesses: Business[]; categories: Category[] }) {
  const colorOf = (id: number) => categories.find((c) => c.id === id)?.color ?? "teal";
  return (
    <section aria-label="Brand yang cocok" className={styles.brandSection}>
      <h2 className={styles.resultHead}>Brand</h2>
      <ul className={rankingStyles.list}>
        {businesses.map((b) => (
          <li key={b.id} className={`${rankingStyles.row} ${styles.brandRow}`}>
            <Link href={`/bisnis/${b.slug}`} className={rankingStyles.mid}>
              <span className={rankingStyles.code} style={{ "--c": `var(--${colorOf(b.categoryId)})` } as React.CSSProperties}>
                {b.logoUrl ? <img src={b.logoUrl} alt="" className={styles.brandLogo} /> : b.standCode || b.name.slice(0, 2).toUpperCase()}
              </span>
              <span>
                <b>{b.name}</b>
                <small>
                  {b.standCode ? `Stan ${b.standCode} · ` : ""}
                  {standStatusLabel[b.standStatus].label}
                </small>
              </span>
            </Link>
            <span className={styles.brandGo} aria-hidden="true"><Icon name="right" size={18} /></span>
          </li>
        ))}
      </ul>
    </section>
  );
}

/** Alamat halaman Jelajahi dengan filter yang sama, di halaman tertentu. */
function pageHref(filters: Props["filters"], page: number) {
  const params = new URLSearchParams();
  if (filters.q) params.set("q", filters.q);
  if (filters.kategori !== null) params.set("kategori", String(filters.kategori));
  if (page > 1) params.set("halaman", String(page));
  const qs = params.toString();
  return qs ? `/jelajahi?${qs}` : "/jelajahi";
}

/** Nomor halaman yang ditampilkan: awal, akhir, dan tetangga halaman aktif; sisanya "…". */
function pageNumbers(page: number, last: number): (number | "gap")[] {
  const wanted = new Set([1, last, page - 1, page, page + 1].filter((n) => n >= 1 && n <= last));
  const sorted = [...wanted].sort((a, b) => a - b);
  const out: (number | "gap")[] = [];
  sorted.forEach((n, i) => {
    if (i > 0 && n - sorted[i - 1] > 1) out.push("gap");
    out.push(n);
  });
  return out;
}

/** Pagination menempel di bawah layar (di atas navigasi bawah HP); hanya tampil bila lebih dari 1 halaman. */
function Pager({ filters, pagination }: { filters: Props["filters"]; pagination: Props["pagination"] }) {
  const { page, lastPage } = pagination;
  if (lastPage <= 1) return null;

  return (
    <nav className={styles.pager} aria-label="Halaman produk">
      <div className={styles.pagerBar}>
        {page > 1 ? (
          <Link
            href={pageHref(filters, page - 1)}
            className={`${styles.pagerStep} ${styles.flip}`}
            aria-label="Halaman sebelumnya"
          >
            <Icon name="right" size={16} />
          </Link>
        ) : (
          <span className={`${styles.pagerStep} ${styles.flip}`} aria-hidden="true">
            <Icon name="right" size={16} />
          </span>
        )}
        {pageNumbers(page, lastPage).map((n, i) =>
          n === "gap" ? (
            <span key={`gap${i}`} className={styles.pagerGap} aria-hidden="true">
              …
            </span>
          ) : (
            <Link
              key={n}
              href={pageHref(filters, n)}
              className={n === page ? `${styles.pagerNum} ${styles.pagerOn}` : styles.pagerNum}
              aria-current={n === page ? "page" : undefined}
              aria-label={`Halaman ${n}`}
            >
              {n}
            </Link>
          ),
        )}
        {page < lastPage ? (
          <Link href={pageHref(filters, page + 1)} className={styles.pagerStep} aria-label="Halaman berikutnya">
            <Icon name="right" size={16} />
          </Link>
        ) : (
          <span className={styles.pagerStep} aria-hidden="true">
            <Icon name="right" size={16} />
          </span>
        )}
      </div>
    </nav>
  );
}
