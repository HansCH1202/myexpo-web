import { Head, Link, router } from "@inertiajs/react";
import { useState } from "react";
import { BusinessProfile } from "@/components/business/BusinessProfile";
import { cx, ui } from "@/components/ui/Controls";
import { Field, form } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import { ImagePicker } from "@/components/ui/ImagePicker";
import { useToast } from "@/components/ui/Toast";
import { instagramUrl, parseInstagram, parseWhatsapp, whatsappUrl } from "@/lib/social";
import type { Business, Category, Voucher } from "@/lib/types";
import { SellerHeader } from "./parts/SellerHeader";
import { firstError, imageField } from "./parts/upload";
import s from "./parts/seller.module.css";
import p from "./parts/profil.module.css";

type SellerBusiness = Business & { category2Id: number | null };
type Props = { business: SellerBusiness; categories: Category[]; live: boolean; vouchers: Voucher[] };

/** Nilai awal form dari data bisnis tersimpan. */
const initial = (b: SellerBusiness) => ({
  categoryId: b.categoryId || 0,
  category2Id: b.category2Id ?? 0,
  tagline: b.tagline,
  description: b.description,
  instagram: b.instagram ?? "",
  whatsapp: b.whatsapp ? `+${b.whatsapp}` : "",
  logoUrl: b.logoUrl,
  bannerUrl: b.bannerUrl,
});

export default function Profil({ business, categories, live, vouchers }: Props) {
  const toast = useToast();
  const saved = initial(business);
  const [v, setV] = useState(saved);
  const [busy, setBusy] = useState(false);
  const set = <K extends keyof typeof v>(key: K, value: (typeof v)[K]) => setV((x) => ({ ...x, [key]: value }));
  const dirty = (Object.keys(v) as (keyof typeof v)[]).some((k) => v[k] !== saved[k]);

  const ig = parseInstagram(v.instagram);
  const wa = parseWhatsapp(v.whatsapp);
  // Preview memakai Kategori Produk 1 yang sedang dipilih.
  const category = categories.find((c) => c.id === v.categoryId) ?? categories[0];

  // Preview memakai isian yang sedang diketik, belum disimpan.
  const draft: Business = {
    ...business,
    tagline: v.tagline.trim(),
    description: v.description.trim(),
    instagram: ig.value,
    whatsapp: wa.value,
    logoUrl: v.logoUrl,
    bannerUrl: v.bannerUrl,
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    router.post(
      "/penjual/profil",
      {
        // Kategori kedua tidak dipakai lagi: dikosongkan saat profil disimpan.
        category2_id: "",
        tagline: v.tagline,
        description: v.description,
        instagram: v.instagram,
        whatsapp: v.whatsapp,
        ...imageField("logo", v.logoUrl, business.logoUrl),
        ...imageField("banner", v.bannerUrl, business.bannerUrl),
      },
      {
        forceFormData: true,
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onSuccess: (page) => {
          const fresh = (page.props as unknown as Props).business;
          if (fresh) setV(initial(fresh));
        },
        onError: (errors) => toast(firstError(errors) ?? "Profil belum tersimpan."),
      },
    );
  };

  return (
    <>
      <Head title="Profil Bisnis" />
      <MobileProfileBar />
      <div className={p.desktopTitle}>
        <SellerHeader title="Profil Bisnis" showPhase={false} />
      </div>
      <section className={s.board}>
        <div className={p.layout}>
          <form className={cx(s.card, s.pad, form.form)} onSubmit={submit}>
            <div className={s.cardH}>
              <h2>Informasi Bisnis</h2>
            </div>

            <ImagePicker shape="banner" label="Banner profil" value={v.bannerUrl} onChange={(url) => set("bannerUrl", url)} />
            <ImagePicker shape="avatar" label="Foto profil" value={v.logoUrl} onChange={(url) => set("logoUrl", url)} />

            <div className={form.row}>
              <Field label="Nama bisnis">
                {(id) => <input id={id} className={cx(form.input, form.body)} value={business.name} disabled />}
              </Field>
              <Field label="Lokasi stan">
                {(id) => (
                  <input
                    id={id}
                    className={cx(form.input, form.body)}
                    value={business.standCode ? `${business.standCode}${business.zone ? ` — Pulau ${business.zone}` : ""}` : "Belum ditentukan"}
                    disabled
                  />
                )}
              </Field>
            </div>
            <Field label="Kategori Produk">
              {(id) => (
                // Diatur panitia (terkait denah stan); penjual hanya melihat.
                <input id={id} className={cx(form.input, form.body)} value={category?.name ?? "Belum ditentukan"} disabled />
              )}
              </Field>
            <Field label="Tagline" hint={`${v.tagline.length}/140`}>
              {(id) => (
                <input
                  id={id}
                  className={cx(form.input, form.body)}
                  value={v.tagline}
                  maxLength={140}
                  placeholder="Contoh: Kopi susu gula aren racikan mahasiswa"
                  onChange={(e) => set("tagline", e.target.value)}
                />
              )}
            </Field>
            <Field label="Deskripsi singkat" hint={`${v.description.length}/2000`}>
              {(id) => (
                <textarea
                  id={id}
                  className={cx(form.input, form.body)}
                  value={v.description}
                  maxLength={2000}
                  rows={4}
                  placeholder="Apa yang membuat bisnismu istimewa? Bahan, proses, atau cerita kelompok."
                  onChange={(e) => set("description", e.target.value)}
                />
              )}
            </Field>
            <div className={form.row}>
              <Field label="Instagram (opsional)" hint={<LinkHint error={ig.error} url={ig.value ? instagramUrl(ig.value) : null} />}>
                {(id) => (
                  <input
                    id={id}
                    className={cx(form.input, form.body)}
                    value={v.instagram}
                    autoCapitalize="none"
                    inputMode="url"
                    aria-invalid={Boolean(ig.error)}
                    placeholder="instagram.com/kopisenja.feb"
                    onChange={(e) => set("instagram", e.target.value)}
                  />
                )}
              </Field>
              <Field label="WhatsApp (opsional)" hint={<LinkHint error={wa.error} url={wa.value ? whatsappUrl(wa.value) : null} />}>
                {(id) => (
                  <input
                    id={id}
                    className={cx(form.input, form.body)}
                    value={v.whatsapp}
                    inputMode="tel"
                    aria-invalid={Boolean(wa.error)}
                    placeholder="0812 3456 7890 atau wa.me/62…"
                    onChange={(e) => set("whatsapp", e.target.value)}
                  />
                )}
              </Field>
            </div>

            <div className={cx(form.actions, p.saveRow)}>
              {dirty ? (
                <button type="button" className={ui.btn} onClick={() => setV(saved)}>
                  Batal
                </button>
              ) : null}
              <button type="submit" className={cx(ui.btn, ui.solid)} disabled={busy || !dirty || Boolean(ig.error || wa.error)}>
                Simpan profil
              </button>
            </div>
          </form>

          <div className={cx(s.card, s.pad, p.preview)}>
            <span className={cx(s.previewLabel, p.previewTitle)}>Preview Halaman Pengunjung</span>
            <BusinessProfile business={draft} category={category} live={live} vouchers={vouchers} hideVouchers />
          </div>
        </div>
      </section>
    </>
  );
}

/** Petunjuk di bawah kolom tautan: hasil tautan yang bisa dicoba, atau pesan salah. */
function LinkHint({ error, url }: { error?: string; url: string | null }) {
  if (error) return <span className={p.err}>{error}</span>;
  if (!url) return "Tempel tautan, username, atau nomor.";
  return (
    <a href={url} target="_blank" rel="noopener noreferrer" className={p.link}>
      {url.replace("https://", "")}
    </a>
  );
}

/**
 * HP/tablet (<1024px): Profil Bisnis dibuka dari logo brand di header, bukan dari menu bawah.
 * Bar ini menutupi header aplikasi: tombol kembali, judul, akun (ganti password), dan keluar.
 */
function MobileProfileBar() {
  const back = () => {
    if (window.history.length > 1) {
      window.history.back();
    } else {
      router.visit("/penjual");
    }
  };

  return (
    <header className={p.mobileBar}>
      <button type="button" className={p.barBtn} onClick={back} aria-label="Kembali">
        <Icon name="left" size={20} />
      </button>
      <h1 className={p.barTitle}>Profil Bisnis</h1>
      <Link href="/akun/password" className={p.barBtn} aria-label="Akun &amp; ganti password" title="Akun & ganti password">
        <Icon name="user" size={18} />
      </Link>
      <Link href="/keluar" method="post" as="button" className={p.barLogout}>
        Keluar
      </Link>
    </header>
  );
}
