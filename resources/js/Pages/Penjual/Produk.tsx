import { Head, router } from "@inertiajs/react";
import { useConfirm } from "@/components/ui/ConfirmDialog";
import { useLayoutEffect, useRef, useState } from "react";
import { standStatusLabel } from "@/components/business/StatusPill";
import type { ProductView } from "@/components/product/types";
import { ProductVisual } from "@/components/product/ProductVisual";
import { cx, ui } from "@/components/ui/Controls";
import { Field, form, parseRupiah } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import { ImagePicker } from "@/components/ui/ImagePicker";
import { Sheet, sheetFooter } from "@/components/ui/Sheet";
import { useToast } from "@/components/ui/Toast";
import { formatNumber, formatRupiah } from "@/lib/format";
import type { Business, Category, Product } from "@/lib/types";
import { PencilIcon, TrashIcon } from "./parts/ActionIcons";
import { SellerHeader } from "./parts/SellerHeader";
import { firstError, imageField } from "./parts/upload";
import s from "./parts/seller.module.css";
import pm from "./parts/produk.module.css";
import ps from "@/components/product/product.module.css";
import { CardHead, ProductCard } from "@/components/product/ProductCard";
import { CategoryDivider } from "@/components/product/CategoryChips";
import { StickerTag } from "@/components/product/StickerTag";
import { categoryIcon } from "@/components/product/categoryIcon";

type SellerProduct = Product & { upvotes: number };
type Props = {
  business: Business;
  category: Category;
  products: SellerProduct[];
  /** Peringkat Terpopuler hari ini untuk produk sendiri (id => #). */
  popular: Record<string, number>;
  live: boolean;
  /** Brand kategori Demo Apps: boleh membuat produk berupa link web/app. */
  isDemoBrand: boolean;
};

export default function Produk({ business, category, products, popular, live, isDemoBrand }: Props) {
  const [confirm, confirmDialog] = useConfirm();
  const toast = useToast();
  const [selectedId, setSelectedId] = useState<string | null>(null);
  const [editing, setEditing] = useState<SellerProduct | "new" | null>(null);
  const selected = products.find((p) => p.id === selectedId) ?? products[0];

  const patch = (p: SellerProduct, data: Record<string, unknown>) =>
    router.patch(`/penjual/produk/${p.id}`, data as never, { preserveScroll: true });

  const remove = async (p: SellerProduct) => {
    const ok = await confirm({
      title: "Hapus produk?",
      message: `“${p.name}” dihapus dari katalog. Upvote dan wishlist produk ini ikut terhapus.`,
      confirmLabel: "Hapus",
      danger: true,
    });
    if (!ok) return;
    router.delete(`/penjual/produk/${p.id}`, {
      preserveScroll: true,
      onSuccess: () => {
        if (selectedId === p.id) setSelectedId(null);
      },
    });
  };

  return (
    <>
      <Head title="Produk" />
      <SellerHeader
        title="Produk"
        showPhase={false}
        actions={
          <button type="button" className={cx(ui.btn, ui.solid)} onClick={() => setEditing("new")}>
            <Icon name="plus" size={14} />
            Tambah produk
          </button>
        }
      />
      <section className={s.board}>
        <div className={s.card}>
          <div className={s.pad} style={{ paddingBottom: 0 }}>
            <div className={s.cardH}>
              <h2>Katalog</h2>
              <span className={cx(s.count, "num")} title="Jumlah produk">
                {products.length}
              </span>
            </div>
          </div>
          {products.length ? (
            <ul className={s.list} style={{ marginTop: 8 }}>
              {products.map((p) => (
                <li key={p.id} className={cx(s.item, pm.itemRoomy, selected?.id === p.id && s.itemSel, !p.isAvailable && s.muted)}>
                  <button
                    type="button"
                    onClick={() => setSelectedId(p.id)}
                    style={{ display: "flex", gap: 12, alignItems: "center", flex: 1, minWidth: 0, textAlign: "left" }}
                    aria-pressed={selected?.id === p.id}
                  >
                    <span className={pm.thumb}>
                      <ProductVisual name={p.name} color={category.color} size="sm" src={p.imageUrl} />
                      {/* Produk Terpopuler hari ini: label piala + peringkat, menimpa bawah foto. */}
                      {popular[p.id] ? (
                        <span className={cx(pm.thumbTag, ps.tagOnLogo)}>
                          <StickerTag color="orange" icon="trophy" iconSize={12} title={`Terpopuler #${popular[p.id]}`}>
                            #{popular[p.id]}
                          </StickerTag>
                        </span>
                      ) : null}
                    </span>
                    <span className={s.itemBody}>
                      <b>{p.name}</b>
                      <span className={pm.stats}>
                        {p.demoUrl ? <span>Demo web</span> : <span className="num">{formatRupiah(p.price)}</span>}
                      </span>
                    </span>
                  </button>
                  <div className={pm.rowActions}>
                    <span className={cx(s.votePill, pm.votePillTall, "num")} title={`${formatNumber(p.upvotes)} upvote`}>
                      <Icon name="up" size={13} />
                      {formatNumber(p.upvotes)}
                      <span className={s.voteWord}>upvote</span>
                    </span>
                    <i className={pm.rowSep} aria-hidden="true" />
                    <button
                      type="button"
                      className={cx(ui.btn, ui.sm, pm.availBtn)}
                      title={p.isAvailable ? "Tandai habis" : "Tandai tersedia"}
                      onClick={() => patch(p, { is_available: !p.isAvailable })}
                    >
                      {p.isAvailable ? "Tersedia" : <span style={{ color: "var(--down)" }}>Habis</span>}
                    </button>
                    <button type="button" className={cx(ui.btn, ui.sm)} onClick={() => setEditing(p)}>
                      <PencilIcon />
                      Ubah
                    </button>
                    <button type="button" className={cx(ui.btn, ui.sm, s.danger)} onClick={() => remove(p)}>
                      <TrashIcon />
                      Hapus
                    </button>
                  </div>
                </li>
              ))}
            </ul>
          ) : (
            <p className={ui.note} style={{ padding: 16 }}>
              Belum ada produk. Tambahkan produk pertama agar pengunjung bisa menemukan bisnismu.
            </p>
          )}
        </div>

        {/* Pemisah hias seperti di sisi pengunjung. */}
        <CategoryDivider className={pm.divider} />

        <div className={pm.previewPlain}>
          <span className={s.previewLabel}>Preview di Jelajahi</span>
          {selected ? (
            <div className={pm.preview}>
              <div className={pm.previewCard}>
                <VisitorCardPreview product={selected} business={business} category={category} popularRank={popular[selected.id]} />
              </div>
              <div className={pm.previewDetail}>
                <DetailPreview product={selected} business={business} category={category} live={live} popularRank={popular[selected.id]} />
              </div>
            </div>
          ) : (
            <p className={ui.note}>Pilih atau tambah produk untuk melihat preview.</p>
          )}
        </div>
      </section>

      <Sheet open={editing !== null} onClose={() => setEditing(null)} title="Form produk" size="lg">
        {editing !== null ? (
          <ProductForm
            key={editing === "new" ? "new" : editing.id}
            product={editing === "new" ? null : editing}
            business={business}
            category={category}
            popularRank={editing === "new" ? undefined : popular[editing.id]}
            isDemoBrand={isDemoBrand}
            onDone={() => setEditing(null)}
            onError={(m) => toast(m)}
          />
        ) : null}
      </Sheet>
      {confirmDialog}
    </>
  );
}

/**
 * Kartu di daftar: komponen kartu pengunjung yang ASLI (ProductCard), diisi data produk sendiri.
 * Dibungkus `inert` supaya tombol upvote/wishlist/buka detail tidak bisa dipakai di preview.
 */
function VisitorCardPreview({
  product,
  business,
  category,
  popularRank,
}: {
  product: SellerProduct;
  business: Business;
  category: Category;
  popularRank?: number;
}) {
  const view: ProductView = {
    ...product,
    business: {
      slug: business.slug,
      name: business.name,
      standCode: business.standCode ?? "-",
      batch: business.batch,
      standStatus: business.standStatus,
      logoUrl: business.logoUrl,
    },
    category,
    upvoted: false,
    wished: false,
    popular: popularRank ? { label: "Terpopuler", rank: popularRank } : null,
  };
  // Deskripsi lebih dari 2 baris: tampilkan "… baca selengkapnya" di ujung baris kedua.
  const frame = useRef<HTMLDivElement>(null);
  const [long, setLong] = useState(false);
  useLayoutEffect(() => {
    const desc = frame.current?.querySelector<HTMLElement>('[class*="_cardDesc_"]');
    if (!desc) return setLong(false);
    const check = () => setLong(desc.scrollHeight > desc.clientHeight + 1);
    check();
    const ro = new ResizeObserver(check);
    ro.observe(desc);
    return () => ro.disconnect();
  }, [product.description]);
  return (
    <div ref={frame} inert className={cx(pm.cardFrame, long && pm.descLong)}>
      <ProductCard product={view} />
    </div>
  );
}

/**
 * Isi detail produk persis seperti sheet "Detail produk" di sisi pengunjung (markup & kelas sama
 * dengan components/product/ProductSheet), tapi statis: tombol tidak menjalankan aksi.
 */
function DetailPreview({
  product,
  business,
  category,
  live,
  popularRank,
}: {
  product: SellerProduct;
  business: Business;
  category: Category;
  live: boolean;
  popularRank?: number;
}) {
  return (
    <div className={pm.sheetFrame}>
      <div className={ps.detail}>
        <div className={ps.detailPhoto}>
          <ProductVisual name={product.name || "?"} color={category.color} size="lg" src={product.imageUrl} />
        </div>
        <div className={ps.detailBody}>
          <div className={ps.tags}>
            <StickerTag color={category.color} icon={categoryIcon(category.slug)} iconSize={16}>
              {category.name}
            </StickerTag>
            {popularRank ? (
              <StickerTag color="orange" icon="trophy" iconSize={16}>
                Terpopuler #{popularRank}
              </StickerTag>
            ) : null}
          </div>
          <div className={ps.detailTitle}>
            <h2>{product.name || "Nama produk"}</h2>
            {product.demoUrl ? null : <div className={cx(ps.detailPrice, "num")}>{formatRupiah(product.price)}</div>}
          </div>
          <p className={ps.desc}>{product.description || "Belum ada deskripsi."}</p>
          <div className={cx(ps.card, ps.detailCard)} style={{ "--c": `var(--${category.color})` } as React.CSSProperties}>
            <CardHead
              businessName={business.name}
              standCode={business.standCode ?? "-"}
              logoUrl={business.logoUrl}
              categoryName={category.name}
              categorySlug={category.slug}
              color={category.color}
              tag={false}
              aside={
                <>
                  <span className={ps.mapLink}>
                    <Icon name="map" size={14} />
                    Lihat di peta
                  </span>
                </>
              }
            />
            {/* Hari acara: status stan menempel di bawah logo (gaya label). */}
            {live ? (
              <span className={cx(ps.logoStatus, ps.tagOnLogo)}>
                <StickerTag color={standStatusLabel[business.standStatus].color}>{standStatusLabel[business.standStatus].label}</StickerTag>
              </span>
            ) : null}
          </div>
          <div className={ps.actions}>
            <span className={cx(ui.btn, ps.grow, ps.detailCta, pm.static)} aria-hidden="true">
              <Icon name="store" size={14} />
              Detail bisnis
            </span>
            <span className={ps.grow}>
              <span className={cx(ps.upv, ps.upvOutline)}>
                <Icon name="up" size={14} />
                <span>Upvote</span>
                <span className={cx("num", ps.upvCount)}>{formatNumber(product.upvotes)}</span>
              </span>
            </span>
            <span className={ps.wish} aria-hidden="true">
              <span className={ps.heart}>
                <Icon name="heart" size={15} />
              </span>
            </span>
            <span className={cx(ui.btn, ps.iconBtn)} aria-hidden="true">
              <Icon name="link" size={15} />
            </span>
          </div>
        </div>
      </div>
    </div>
  );
}

function ProductForm({
  product,
  business,
  category,
  popularRank,
  isDemoBrand,
  onDone,
  onError,
}: {
  product: SellerProduct | null;
  business: Business;
  category: Category;
  popularRank?: number;
  isDemoBrand: boolean;
  onDone: () => void;
  onError: (message: string) => void;
}) {
  const [name, setName] = useState(product?.name ?? "");
  const [description, setDescription] = useState(product?.description ?? "");
  // Status tersedia/habis diatur dari tombol di Katalog; form hanya meneruskan nilai saat ini.
  const isAvailable = product?.isAvailable ?? true;
  const [imageUrl, setImageUrl] = useState<string | null>(product?.imageUrl ?? null);
  const [priceText, setPriceText] = useState(product ? String(product.price) : "");
  const [busy, setBusy] = useState(false);
  // Produk Demo apps: nama + link + deskripsi; harga 0, gambar diambil server dari link.
  const [isDemo, setIsDemo] = useState(Boolean(product?.demoUrl));
  const [demoUrl, setDemoUrl] = useState(product?.demoUrl ?? "");
  const price = isDemo ? 0 : parseRupiah(priceText);

  return (
    <form
      className={form.form}
      onSubmit={(e) => {
        e.preventDefault();
        router.post(
          product ? `/penjual/produk/${product.id}` : "/penjual/produk",
          {
            name,
            description,
            price,
            is_available: isAvailable,
            ...(isDemo ? { is_demo: 1, demo_url: demoUrl.trim() } : imageField("image", imageUrl, product?.imageUrl ?? null)),
          },
          {
            forceFormData: true,
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: (page) => {
              if (!(page.props as { notice?: { error?: string | null } }).notice?.error) onDone();
            },
            onError: (errors) => onError(firstError(errors) ?? "Produk belum tersimpan."),
          },
        );
      }}
    >
      <h2>{product ? "Ubah produk" : "Tambah produk"}</h2>
      <div className={pm.formCols}>
        <div className={pm.formFields}>
          {isDemoBrand ? (
            <button
              type="button"
              className={cx(s.toggleBtn, pm.demoToggle)}
              aria-pressed={isDemo}
              onClick={() => setIsDemo((v) => !v)}
            >
              <span className={s.toggle} aria-hidden="true" />
              <span>
                <b>Demo apps</b>
                <small>Tanpa harga. Pengunjung membuka link web/app-mu.</small>
              </span>
            </button>
          ) : null}
          {isDemo ? (
            <p className={cx(ui.note, pm.demoNote)}>
              <Icon name="info" size={15} />
              Gambar preview diambil otomatis dari link saat disimpan.
            </p>
          ) : (
            <ImagePicker shape="product" label="Foto produk" value={imageUrl} onChange={setImageUrl} />
          )}
          <Field label={isDemo ? "Nama web/app" : "Nama produk"}>
            {(id) => (
              <input
                id={id}
                className={cx(form.input, form.body)}
                value={name}
                maxLength={80}
                placeholder={isDemo ? "Contoh: AntreKu" : "Contoh: Es Kopi Susu Aren"}
                required
                onChange={(e) => setName(e.target.value)}
              />
            )}
          </Field>
          {isDemo ? (
            <Field label="Link web/app">
              {(id) => (
                <input
                  id={id}
                  type="url"
                  className={cx(form.input, form.body)}
                  value={demoUrl}
                  maxLength={500}
                  placeholder="https://"
                  pattern="https://.+"
                  title="Alamat lengkap yang diawali https://"
                  required
                  onChange={(e) => setDemoUrl(e.target.value)}
                />
              )}
            </Field>
          ) : (
            <Field label="Harga (Rp)">
              {(id) => (
                <input
                  id={id}
                  className={cx(form.input, form.body)}
                  inputMode="numeric"
                  value={priceText}
                  placeholder="Contoh: 18000"
                  required
                  onChange={(e) => setPriceText(e.target.value.replace(/[^\d]/g, ""))}
                />
              )}
            </Field>
          )}
          <Field label="Deskripsi" hint={`${description.length}/1000`}>
            {(id) => (
              <textarea
                id={id}
                className={cx(form.input, form.body)}
                value={description}
                maxLength={1000}
                placeholder={
                  isDemo
                    ? "Contoh: Aplikasi antrean kantin. Pesan dari HP, ambil saat nomor dipanggil."
                    : "Contoh: Espresso robusta, susu segar, dan gula aren cair. Dibuat per cup di stan."
                }
                rows={3}
                onChange={(e) => setDescription(e.target.value)}
              />
            )}
          </Field>
        </div>

        <div className={pm.formPreview}>
          <VisitorCardPreview
            product={{
              id: product?.id ?? "baru",
              businessId: business.id,
              name: name || "Nama produk",
              description,
              price,
              isAvailable,
              imageUrl: isDemo ? (product?.demoUrl === demoUrl ? (product?.imageUrl ?? null) : null) : imageUrl,
              demoUrl: isDemo ? demoUrl || "https://" : null,
              upvotes: product?.upvotes ?? 0,
            }}
            business={business}
            category={category}
            popularRank={popularRank}
          />
        </div>
      </div>

      <div className={sheetFooter}>
        <button type="submit" className={cx(ui.btn, ui.solid)} disabled={busy}>
          Simpan
        </button>
      </div>
    </form>
  );
}
