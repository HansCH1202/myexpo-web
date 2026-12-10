import { Head, router } from "@inertiajs/react";
import { useState } from "react";
import type { EventView } from "@/components/passport/PassportCard";
import type { ProductView } from "@/components/product/types";
import { RankingList, type Board, type RankingData } from "@/components/ranking/RankingList";
import { PageIntro } from "@/components/ui/EmptyState";
import introStyles from "./intro.module.css";
import { Tabs } from "@/components/ui/Controls";
import { CategoryDivider } from "@/components/product/CategoryChips";
import { CategoryFilter } from "@/components/product/CategoryFilter";
import filterStyles from "./jelajahi.module.css";
import type { Category } from "@/lib/types";

type Props = {
  filters: { kategori: number | null };
  categories: Category[];
  event: EventView;
  live: boolean;
  ranking: RankingData;
  products: ProductView[];
};

export default function Ranking({ filters, categories, event, live, ranking, products }: Props) {
  const [board, setBoard] = useState<Board>("popular");
  const categoryId = filters.kategori;
  // Jumlah baris papan yang tampil: produk (Popular Today) atau stan (Stand Populer).
  const productIds = new Set(products.map((p) => p.id));
  const found =
    board === "popular"
      ? { count: ranking.popular.filter((r) => productIds.has(r.productId)).length, unit: "produk" }
      : { count: live ? ranking.crowded.length : 0, unit: "stan" };

  return (
    <>
      <Head title="Ranking" />
      <div className={introStyles.card}>
        <PageIntro
          title="Ranking"
          actions={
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
          }
        >
          Popular Today dari upvote produk, Stand Populer dari check-in unik per stan.
        </PageIntro>
      </div>
      <CategoryDivider className={filterStyles.dividerTight} />
      {/* Filter kategori untuk kedua papan (Stand Populer: sebelum acara tetap 0 stan). */}
      {/* Sama dengan Jelajahi: jumlah di kiri, filter kategori di kanan (layar lebar). */}
      <CategoryFilter
        categories={categories}
        value={categoryId}
        onChange={(id) =>
          router.get("/ranking", id === null ? {} : { kategori: String(id) }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
          })
        }
        wide={
          <>
            Ditemukan: <b className="num">{found.count}</b> {found.unit}
          </>
        }
        count={
          <>
            <b className="num">{found.count}</b> {found.unit}
          </>
        }
      />
      <RankingList
        board={board}
        ranking={ranking}
        products={products}
        categories={categories}
        live={live}
        startsOn={event.startsOn}
        categoryId={categoryId}
      />
    </>
  );
}
