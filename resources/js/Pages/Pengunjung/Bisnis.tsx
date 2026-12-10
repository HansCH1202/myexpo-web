import { EmptyCard } from "@/components/product/EmptyCard";
import { Head, Link, usePage } from "@inertiajs/react";
import { useEffect } from "react";
import { BusinessProfile } from "@/components/business/BusinessProfile";
import { PostCard, PostGrid } from "@/components/feed/PostCard";
import type { PostView } from "@/components/feed/types";
import { ProductGrid } from "@/components/product/ProductCard";
import type { ProductView } from "@/components/product/types";
import { cx, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { useToast } from "@/components/ui/Toast";
import { CountBadge, VoucherGrid } from "@/components/voucher/VoucherCard";
import { CategoryDivider } from "@/components/product/CategoryChips";
import introStyles from "./intro.module.css";
import type { VoucherView } from "@/components/voucher/types";
import { islandOfStand } from "@/lib/layout";
import { recordProfileVisit, shareBusiness } from "@/lib/share";
import type { Business, Category } from "@/lib/types";
import bv from "./bisnis.module.css";
import productStyles from "@/components/product/product.module.css";

type Props =
  | { business: null }
  | {
      business: Business;
      category: Category;
      live: boolean;
      products: ProductView[];
      posts: PostView[];
      vouchers: VoucherView[];
    };

export default function Bisnis(props: Props) {
  const toast = useToast();
  const role = usePage().props.auth.user?.role;
  const slug = props.business?.slug;

  // Kunjungan profil dicatat setelah halaman tampil (server menghitung sekali per orang per hari).
  // Penjual (pratinjau profil sendiri) dan panitia tidak dihitung.
  useEffect(() => {
    if (slug && (role === undefined || role === "visitor")) recordProfileVisit(slug);
  }, [slug, role]);

  if (!props.business) {
    return (
      <>
        <Head title="Bisnis tidak ditemukan" />
        <EmptyCard art="store" title="Bisnis tidak ditemukan" primary={{ label: "Lihat daftar stan", icon: "map", href: "/peta" }}>
          Mungkin tautannya salah atau bisnis ini sedang disembunyikan panitia.
        </EmptyCard>
      </>
    );
  }

  const { category, live, products, posts, vouchers } = props;
  // Pulau dihitung dari denah bila kolom zone belum diisi panitia.
  const business = { ...props.business, zone: props.business.zone || islandOfStand(props.business.standCode) || "" };
  const productById = new Map(products.map((p) => [p.id, p]));

  const share = () =>
    shareBusiness({
      slug: business.slug,
      title: business.name,
      source: "profil",
      onCopied: () => toast("Tautan bisnis disalin", "copy"),
    });

  return (
    <>
      <Head title={business.name} />
      <BusinessProfile
        business={business}
        category={category}
        live={live}
        vouchers={vouchers}
        voucherSlot={<VoucherGrid vouchers={vouchers} showSource={false} />}
        headingLevel={1}
        actions={
          <>
            <Link href={`/peta?stan=${business.standCode}${business.batch === 2 ? "&batch=2" : ""}`} className={productStyles.cta}>
              <Icon name="map" size={14} />
              Lihat di peta
            </Link>
            <button type="button" className={ui.btn} onClick={share}>
              <Icon name="link" size={14} />
              Salin tautan
            </button>
          </>
        }
      />

      {/* Section tanpa bingkai, judul seperti Beranda/Aktivitas (2px lebih kecil) + pemisah hias. */}
      <CategoryDivider />
      <div className={cx(ui.secH, introStyles.secRow)}>
        <span className={bv.titleRow}>
          <h2 className={bv.secTitle}>Katalog</h2>
          <CountBadge count={products.length} />
        </span>
      </div>
      {products.length ? (
        <ProductGrid products={products} />
      ) : (
        <EmptyCard art="standSoon" title="Katalog segera hadir" compact>
          {business.name} belum memasang produknya. Cek lagi nanti, atau mampir langsung ke stannya.
        </EmptyCard>
      )}

      {posts.length ? (
        <>
          <CategoryDivider />
          <div className={cx(ui.secH, introStyles.secRow)}>
            <span className={bv.titleRow}>
              <h2 className={bv.secTitle}>Pembaruan Bisnis</h2>
              <CountBadge count={posts.length} />
            </span>
          </div>
          <PostGrid>
            {posts.map((p) => (
              <PostCard key={p.id} post={p} product={p.productId ? productById.get(p.productId) : undefined} />
            ))}
          </PostGrid>
        </>
      ) : null}
    </>
  );
}
