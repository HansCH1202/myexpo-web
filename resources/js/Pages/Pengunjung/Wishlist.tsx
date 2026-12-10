import { CategoryDivider } from "@/components/product/CategoryChips";
import { CategoryFilter } from "@/components/product/CategoryFilter";
import filterStyles from "./jelajahi.module.css";
import { useState } from "react";
import type { Category } from "@/lib/types";
import { EmptyCard } from "@/components/product/EmptyCard";
import { Head, Link } from "@inertiajs/react";
import { ProductGrid } from "@/components/product/ProductCard";
import type { ProductView } from "@/components/product/types";
import { PageIntro } from "@/components/ui/EmptyState";
import { Icon } from "@/components/ui/Icon";
import introStyles from "./intro.module.css";
import productStyles from "@/components/product/product.module.css";

/** Wishlist pribadi. (Tautan berbagi publik belum tersedia di versi ini.) */
export default function Wishlist({ products, categories }: { products: ProductView[]; categories: Category[] }) {
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const category = categories.find((c) => c.id === categoryId) ?? null;
  const shown = categoryId === null ? products : products.filter((p) => p.category.id === categoryId);
  const stands = new Set(shown.map((p) => p.businessId)).size;

  return (
    <>
      <Head title="Wishlist" />
      {/* Kartu judul seperti halaman lain; tombol peta di pojok kanan bila wishlist berisi. */}
      <div className={introStyles.card}>
        <PageIntro
          title="Wishlist"
          actions={
            products.length ? (
              <Link href="/peta" className={productStyles.cta}>
                <Icon name="map" size={14} />
                Lihat peta stan
              </Link>
            ) : undefined
          }
        >
          Produk yang kamu simpan, supaya di hari acara tinggal datang ke stannya.
        </PageIntro>
      </div>
      {/* Rapat ke dropdown hanya bila ada dropdown (wishlist berisi). */}
      <CategoryDivider className={products.length ? filterStyles.dividerTight : undefined} />
      {products.length ? (
        <>
          {/* Sama dengan Jelajahi/Ranking: jumlah di kiri, filter kategori di kanan (layar lebar). */}
          <CategoryFilter
            categories={categories}
            value={categoryId}
            onChange={setCategoryId}
            wide={
              <>
                <b className="num">{shown.length}</b> produk dari <b className="num">{stands}</b> stan
              </>
            }
            count={
              <>
                <b className="num">{shown.length}</b> produk dari <b className="num">{stands}</b> stan
              </>
            }
          />
          {shown.length ? (
            <ProductGrid products={shown} />
          ) : (
            <EmptyCard
              art="heart"
              title={`Belum ada wishlist di kategori ${category?.name ?? ""}`}
              primary={{ label: `Jelajahi ${category?.name ?? "produk"}`, icon: "compass", href: `/jelajahi?kategori=${categoryId}` }}
            >
              Ketuk ikon hati di kartu produk {category?.name} untuk menyimpannya di sini.
            </EmptyCard>
          )}
        </>
      ) : (
        <EmptyCard art="heart" title="Wishlist kamu masih kosong" primary={{ label: "Jelajahi produk", icon: "compass", href: "/jelajahi" }}>
          Ketuk ikon hati di kartu produk untuk menyimpannya di sini.
        </EmptyCard>
      )}
    </>
  );
}
