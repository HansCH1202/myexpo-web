import { Head, Link, router, useForm, useHttp } from "@inertiajs/react";
import { useDebounced } from "@/lib/useDebounced";
import { useState } from "react";
import { categoryIcon } from "@/components/product/categoryIcon";
import { EmptyCard } from "@/components/product/EmptyCard";
import productStyles from "@/components/product/product.module.css";
import { StickerTag } from "@/components/product/StickerTag";
import { cx, Pill, Tabs, ui } from "@/components/ui/Controls";
import { PageIntro } from "@/components/ui/EmptyState";
import { Field, form } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import { Select } from "@/components/ui/Select";
import { Sheet } from "@/components/ui/Sheet";
import { useToast } from "@/components/ui/Toast";
import { formatNumber } from "@/lib/format";
import { inBatch, islandOfStand, SLOTS } from "@/lib/layout";
import s from "@/Pages/Penjual/parts/seller.module.css";
import styles from "./admin.module.css";

type AdminBusiness = {
  id: string;
  slug: string;
  name: string;
  programStudy: string | null;
  categoryId: number | null;
  standCode: string | null;
  batch: number;
  isHidden: boolean;
  hiddenReason: string | null;
  productCount: number;
  sellerUsername: string | null;
  logoUrl: string | null;
  color: string;
};

/** Batch jualan: 1 = 14–15 Des, 2 = 16–17 Des, 3 = ikut keduanya. */
const BATCH_OPTIONS: [number, string][] = [
  [1, "Batch 1 (Senin–Selasa)"],
  [2, "Batch 2 (Rabu–Kamis)"],
  [3, "Kedua batch"],
];

type CategoryOption = { id: number; slug: string; name: string; color: string };

type Props = {
  canEdit: boolean;
  viewerName: string;
  summary: { businesses: number; hidden: number; products: number };
  businesses: AdminBusiness[];
  categories: CategoryOption[];
};

type Created = { name: string; standCode: string; username: string };

/** Batch yang bentrok bila slot dipakai di batch ini (sama dengan StandLayout::clashingBatches). */
const clashing = (batch: number) => (batch === 3 ? [1, 2, 3] : [batch, 3]);

/** Kode stan yang sudah terisi di batch ini (selain bisnis `exceptId`). Server tetap mengecek ulang. */
function takenSlots(businesses: AdminBusiness[], batch: number, exceptId?: string) {
  return new Set(
    businesses
      .filter((b) => b.id !== exceptId && b.standCode && clashing(batch).includes(b.batch))
      .map((b) => b.standCode as string),
  );
}

/**
 * Beranda admin: ringkasan + daftar bisnis. Koordinator melihat tanpa tombol ubah
 * (server tetap menolak aksi ubah dari koordinator walau tombolnya dipaksa muncul).
 */
export default function Bisnis({ canEdit, viewerName, summary, businesses, categories }: Props) {
  const toast = useToast();
  const [query, setQuery] = useState("");
  const [batch, setBatch] = useState<"1" | "2">("1");
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<AdminBusiness | null>(null);
  const [created, setCreated] = useState<Created | null>(null);

  // Disaring setelah berhenti mengetik (debounce), supaya daftar tidak berkedip setiap huruf.
  const q = useDebounced(query).trim().toLowerCase();
  const list = businesses.filter(
    (b) =>
      inBatch(b.batch, Number(batch)) &&
      (!q || `${b.name} ${b.standCode ?? ""} ${b.sellerUsername ?? ""}`.toLowerCase().includes(q)),
  );
  const countIn = (n: number) => businesses.filter((b) => inBatch(b.batch, n)).length;

  return (
    <>
      <Head title="Bisnis" />
      <PageIntro
        title="Bisnis"
        actions={
          canEdit ? (
            <button type="button" className={cx(ui.btn, ui.solid)} onClick={() => setAdding(true)}>
              <Icon name="plus" size={14} />
              Daftarkan
            </button>
          ) : null
        }
      />
      {!canEdit ? (
        <p className={ui.note}>Masuk sebagai {viewerName}: kamu bisa melihat semua data, tapi tidak mengubahnya.</p>
      ) : null}

      {/* Gaya sama dengan kartu angka di Dashboard penjual. Angka dari database (bukan contoh). */}
      <section className={cx(s.card, s.kpis, styles.kpisTwo)} aria-label="Ringkasan">
        <div className={s.kpi}>
          <div className={s.kpiH}>
            <div className={s.kpiT}>
              <span className={s.kpiIcon} aria-hidden="true">
                <Icon name="store" size={16} />
              </span>
              Bisnis terdaftar
            </div>
            <div className={s.kpiV}>
              <strong className="num">{formatNumber(summary.businesses)}</strong>
            </div>
          </div>
        </div>
        <div className={s.kpi}>
          <div className={s.kpiH}>
            <div className={s.kpiT}>
              <span className={s.kpiIcon} aria-hidden="true">
                <Icon name="box" size={16} />
              </span>
              Produk
            </div>
            <div className={s.kpiV}>
              <strong className="num">{formatNumber(summary.products)}</strong>
              <span>di katalog</span>
            </div>
          </div>
        </div>
      </section>

      <div className={styles.filterRow}>
        <Tabs
          label="Batch"
          value={batch}
          onChange={setBatch}
          options={[
            { value: "1", label: `Batch 1 · ${countIn(1)}` },
            { value: "2", label: `Batch 2 · ${countIn(2)}` },
          ]}
        />
        <label className={styles.search}>
          <Icon name="search" />
          <span className="visually-hidden">Cari bisnis</span>
          <input
            type="search"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Cari nama brand, kode stan, atau username"
            autoComplete="off"
            enterKeyHint="search"
          />
        </label>
      </div>

      {list.length ? (
        <ul className={styles.list}>
          {list.map((b) => (
            <li key={b.id} className={cx(styles.item, b.isHidden && styles.hidden)}>
              <div className={styles.brand}>
                {/* Logo brand + kode stan menumpang di tengah bawahnya (gaya feed pengunjung). */}
                <span className={styles.logoWrap} style={{ "--c": `var(--${b.color})` } as React.CSSProperties}>
                  <span className={styles.logo}>
                    {b.logoUrl ? <img src={b.logoUrl} alt="" /> : b.name.slice(0, 2).toUpperCase()}
                  </span>
                  {b.standCode ? (
                    <span className={cx(styles.logoTag, productStyles.tagOnLogo, "num")}>
                      <StickerTag color={b.color}>{b.standCode}</StickerTag>
                    </span>
                  ) : null}
                </span>
                <span className={styles.brandText}>
                  <b>{b.name}</b>
                  <small className="num">{formatNumber(b.productCount)} produk</small>
                  {b.isHidden && b.hiddenReason ? <small>Disembunyikan: {b.hiddenReason}</small> : null}
                </span>
              </div>
              {b.isHidden ? <Pill color="down">Disembunyikan</Pill> : null}
              <div className={styles.actions}>
                <a href={`/bisnis/${b.slug}`} className={cx(ui.btn, ui.sm)}>
                  Lihat
                </a>
                <Link href={`/admin/bisnis/${b.id}/metrik`} className={cx(ui.btn, ui.sm)}>
                  <Icon name="chart" size={14} />
                  Metrik
                </Link>
                {canEdit ? (
                  <>
                    <button type="button" className={cx(ui.btn, ui.sm)} onClick={() => setEditing(b)}>
                      Ubah
                    </button>
                  </>
                ) : null}
              </div>
            </li>
          ))}
        </ul>
      ) : q ? (
        <EmptyCard
          art="search"
          title="Brand tidak ditemukan"
          primary={{ label: "Hapus pencarian", icon: "x", onClick: () => setQuery("") }}
        >
          Tidak ada brand di Batch {batch} yang cocok dengan “{query.trim()}”. Coba kata lain atau cek tab batch lain.
        </EmptyCard>
      ) : (
        <EmptyCard art="store" title={`Belum ada brand di Batch ${batch}`}>
          {canEdit ? "Daftarkan brand lewat tombol Daftarkan di atas." : "Brand yang didaftarkan admin akan muncul di sini."}
        </EmptyCard>
      )}

      <Sheet open={adding} onClose={() => setAdding(false)} title="Daftarkan bisnis" size="md">
        {adding ? (
          <AddBusinessForm
            categories={categories}
            businesses={businesses}
            onCreated={(r) => {
              setAdding(false);
              setCreated(r);
              router.reload({ only: ["businesses", "summary"] });
            }}
            onFailed={() => toast("Gagal menyimpan. Muat ulang halaman lalu coba lagi.", "info")}
          />
        ) : null}
      </Sheet>

      <Sheet open={editing !== null} onClose={() => setEditing(null)} title="Ubah bisnis" size="md">
        {editing ? (
          <EditBusinessForm
            business={editing}
            businesses={businesses}
            categories={categories}
            onDone={() => setEditing(null)}
          />
        ) : null}
      </Sheet>

      <Sheet open={created !== null} onClose={() => setCreated(null)} title="Akun penjual dibuat" size="sm">
        {created ? (
          <div className={form.form}>
            <h2>Akun penjual dibuat</h2>
            <p className={ui.note}>
              Stan {created.standCode} · {created.name}. Penjual masuk dengan username <b>{created.username}</b> dan
              password yang kamu isi tadi, lalu wajib menggantinya saat pertama masuk. Berikan lewat jalur pribadi, jangan
              di grup.
            </p>
          </div>
        ) : null}
      </Sheet>
    </>
  );
}

/** Kategori, batch, dan kode stan: dipakai bersama form Daftarkan & Ubah (gaya & ukuran sama). */
function PlaceFields({
  categories,
  businesses,
  exceptId,
  data,
  errors,
  onCategory,
  onBatch,
  onStand,
}: {
  categories: CategoryOption[];
  businesses: AdminBusiness[];
  exceptId?: string;
  data: { category_id: number; batch: number; stand_code: string };
  errors: Partial<Record<"category_id" | "batch" | "stand_code", string>>;
  onCategory: (id: number) => void;
  onBatch: (batch: number, standCode: string) => void;
  onStand: (code: string) => void;
}) {
  const taken = takenSlots(businesses, data.batch, exceptId);
  const freeSlots = SLOTS.filter((x) => !taken.has(x.code));

  return (
    <>
      <Field label="Kategori" hint={errors.category_id}>
        {(id) => (
          <Select
            id={id}
            value={data.category_id}
            onChange={onCategory}
            options={categories.map((c) => ({ value: c.id, label: c.name, color: c.color, icon: categoryIcon(c.slug) }))}
          />
        )}
      </Field>
      <div className={form.row}>
        <Field label="Batch" hint={errors.batch}>
          {(id) => (
            <Select
              id={id}
              value={data.batch}
              // Ganti batch: kosongkan kode stan bila slot itu sudah terisi di batch baru.
              onChange={(v) => onBatch(v, takenSlots(businesses, v, exceptId).has(data.stand_code) ? "" : data.stand_code)}
              options={BATCH_OPTIONS.map(([v, label]) => ({ value: v, label }))}
            />
          )}
        </Field>
        <Field label="Kode stan" hint={errors.stand_code ?? `${freeSlots.length} slot kosong di batch ini`}>
          {(id) => (
            <Select
              id={id}
              value={data.stand_code || null}
              placeholder={freeSlots.length ? "Pilih stan" : "Tidak ada slot kosong"}
              onChange={onStand}
              options={freeSlots.map((x) => ({ value: x.code, label: `${x.code} · Pulau ${islandOfStand(x.code)}` }))}
            />
          )}
        </Field>
      </div>
    </>
  );
}

function AddBusinessForm({
  categories,
  businesses,
  onCreated,
  onFailed,
}: {
  categories: CategoryOption[];
  businesses: AdminBusiness[];
  onCreated: (r: Created) => void;
  onFailed: () => void;
}) {
  const http = useHttp({
    name: "",
    category_id: categories[0]?.id ?? 0,
    stand_code: "",
    batch: 1,
    username: "",
    password: "",
  });
  const { data, setData, errors, processing } = http;

  return (
    <form
      className={cx(form.form, styles.compactForm)}
      onSubmit={(e) => {
        e.preventDefault();
        http
          .post("/admin/bisnis", { onSuccess: (res) => onCreated(res as Created) })
          .catch(() => onFailed());
      }}
    >
      <h2>Daftarkan bisnis</h2>
      <Field label="Nama bisnis" hint={errors.name}>
        {(id) => (
          <input id={id} className={form.input} value={data.name} required maxLength={80} onChange={(e) => setData("name", e.target.value)} />
        )}
      </Field>
      <PlaceFields
        categories={categories}
        businesses={businesses}
        data={data}
        errors={errors}
        onCategory={(v) => setData("category_id", v)}
        onBatch={(batch, stand_code) => setData((d) => ({ ...d, batch, stand_code }))}
        onStand={(v) => setData("stand_code", v)}
      />
      <div className={form.row}>
        <Field label="Username penjual" hint={errors.username ?? "nama brand, mis. Nourish & Nosh"}>
          {(id) => (
            <input
              id={id}
              className={form.input}
              value={data.username}
              required
              maxLength={40}
              autoComplete="off"
              spellCheck={false}
              onChange={(e) => setData("username", e.target.value)}
            />
          )}
        </Field>
        <Field label="Password" hint={errors.password ?? "minimal 8 karakter"}>
          {(id) => (
            <input
              id={id}
              type="password"
              className={form.input}
              value={data.password}
              required
              minLength={8}
              maxLength={200}
              autoComplete="new-password"
              onChange={(e) => setData("password", e.target.value)}
            />
          )}
        </Field>
      </div>
      <div className={form.actions}>
        <button type="submit" className={cx(ui.btn, ui.solid)} disabled={processing || !data.stand_code}>
          Daftarkan &amp; buat akun
        </button>
      </div>
    </form>
  );
}

function EditBusinessForm({
  business,
  businesses,
  categories,
  onDone,
}: {
  business: AdminBusiness;
  businesses: AdminBusiness[];
  categories: CategoryOption[];
  onDone: () => void;
}) {
  const edit = useForm({
    name: business.name,
    category_id: business.categoryId ?? categories[0]?.id ?? 0,
    stand_code: business.standCode ?? "",
    batch: business.batch,
  });
  const { data, setData, errors, processing } = edit;

  return (
    <form
      className={cx(form.form, styles.compactForm)}
      onSubmit={(e) => {
        e.preventDefault();
        edit.patch(`/admin/bisnis/${business.id}`, { preserveScroll: true, onSuccess: onDone });
      }}
    >
      <h2>Ubah {business.name}</h2>
      <p className={ui.note}>Logo, deskripsi, dan kontak diisi penjual dari akunnya sendiri.</p>
      <Field label="Nama bisnis" hint={errors.name}>
        {(id) => (
          <input id={id} className={form.input} value={data.name} required maxLength={80} onChange={(e) => setData("name", e.target.value)} />
        )}
      </Field>
      <PlaceFields
        categories={categories}
        businesses={businesses}
        exceptId={business.id}
        data={data}
        errors={errors}
        onCategory={(v) => setData("category_id", v)}
        onBatch={(batch, stand_code) => setData((d) => ({ ...d, batch, stand_code }))}
        onStand={(v) => setData("stand_code", v)}
      />
      <div className={form.actions}>
        <button type="submit" className={cx(ui.btn, ui.solid)} disabled={processing || !data.stand_code}>
          Simpan
        </button>
      </div>
    </form>
  );
}
