import { ui } from "@/components/ui/Controls";
import { categoryIcon } from "@/components/product/categoryIcon";
import { StickerTag } from "@/components/product/StickerTag";
import { EmptyCard } from "@/components/product/EmptyCard";
import { CategoryDivider } from "@/components/product/CategoryChips";
import { CountBadge } from "@/components/voucher/VoucherCard";
import { Icon } from "@/components/ui/Icon";
import { voucherBenefit } from "@/lib/voucher-rules";
import { formatNumber } from "@/lib/format";
import { formatWhatsapp, instagramUrl, whatsappUrl } from "@/lib/social";
import type { Business, Category, Voucher } from "@/lib/types";
import { standStatusLabel } from "./StatusPill";
import pv from "./profile.module.css";
import productStyles from "@/components/product/product.module.css";

const initials = (name: string) =>
  name
    .split(/\s+/)
    .slice(0, 2)
    .map((w) => w[0])
    .join("")
    .toUpperCase();

/**
 * Profil bisnis untuk pengunjung: kiri kartu identitas (banner + foto profil +
 * tautan sosial + aksi), kanan keterangan (tagline, deskripsi, info stan, voucher).
 * Dipakai di halaman publik /bisnis/[slug] dan di preview Profil Bisnis penjual.
 * Dua kolom bila wadahnya cukup lebar (container query), satu kolom bila sempit.
 */
export function BusinessProfile({
  business,
  category,
  vouchers,
  voucherSlot,
  actions,
  headingLevel = 2,
  live,
  hideVouchers = false,
}: {
  business: Business;
  category: Category;
  vouchers: Voucher[];
  /** Halaman publik: kartu voucher yang bisa diklaim. Preview: ringkasan saja. */
  voucherSlot?: React.ReactNode;
  /** Tombol tambahan di bawah tautan sosial (mis. Lihat di peta, Bagikan). */
  actions?: React.ReactNode;
  headingLevel?: 1 | 2;
  /** Hari acara: tampilkan status stan (Buka/Terbatas/Habis). */
  live: boolean;
  /** Preview Profil Bisnis penjual: tanpa pemisah dan bagian voucher. */
  hideVouchers?: boolean;
}) {
  const Heading = headingLevel === 1 ? "h1" : "h2";
  const tone = { "--c": `var(--${category.color})` } as React.CSSProperties;
  return (
    <article className={pv.root} style={tone}>
      {/* Kartu profil selebar halaman; isinya tetap di tengah dengan lebar terbatas. */}
      <section className={pv.card}>
        <div className={pv.inner}>
          <div className={pv.banner}>
            {/* eslint-disable-next-line @next/next/no-img-element -- data URL lokal di mode demo */}
            {business.bannerUrl ? <img src={business.bannerUrl} alt="" /> : null}
          </div>
          {/* Foto profil (kode stan tampil di samping label kategori). */}
          <div className={pv.avatarWrap}>
            <div className={pv.avatar}>
              {business.logoUrl ? (
                // eslint-disable-next-line @next/next/no-img-element -- data URL lokal di mode demo
                <img src={business.logoUrl} alt={`Foto profil ${business.name}`} />
              ) : (
                <span aria-hidden="true">{initials(business.name)}</span>
              )}
            </div>
            {/* Hari acara: status stan menempel di bawah logo (garis putih). */}
            {live ? (
              <span className={`${pv.statusOnLogo} ${productStyles.tagRow}`}>
                <StickerTag color={standStatusLabel[business.standStatus].color}>{standStatusLabel[business.standStatus].label}</StickerTag>
              </span>
            ) : null}
          </div>
          <div className={pv.identity}>
            <Heading>{business.name}</Heading>
            {/* Label sama persis dengan label di kartu produk (12px, padding 4px 8px, ikon 16). */}
            <div className={`${pv.chips} ${productStyles.tagRow}`}>
              <StickerTag color={category.color} icon={categoryIcon(category.slug)} iconSize={16}>
                {category.name}
              </StickerTag>
              {business.standCode ? (
                <StickerTag color={category.color} icon="map" iconSize={16} title={`Stan ${business.standCode}`}>
                  {business.standCode}
                </StickerTag>
              ) : null}
            </div>
          </div>
          {business.tagline || business.description ? (
            <div className={pv.about}>
              {business.tagline ? <p className={pv.tagline}>{business.tagline}</p> : null}
              {business.description ? <p className={pv.desc}>{business.description}</p> : null}
            </div>
          ) : null}
          {actions ? <div className={pv.actions}>{actions}</div> : null}
          {business.instagram || business.whatsapp ? (
            <div className={pv.links}>
              {business.instagram ? (
                <a href={instagramUrl(business.instagram)} target="_blank" rel="noopener noreferrer" className={ui.btn}>
                  <Icon name="insta" size={15} />@{business.instagram}
                </a>
              ) : null}
              {business.whatsapp ? (
                <a
                  href={whatsappUrl(business.whatsapp)}
                  target="_blank"
                  rel="noopener noreferrer"
                  className={ui.btn}
                  title={`WhatsApp ${formatWhatsapp(business.whatsapp)}`}
                >
                  {/* Nomor tidak ditulis di tombol; cukup ikon WA + "Kontak WA" (nomor tetap di tautan). */}
                  <Icon name="chat" size={15} />
                  Kontak WA
                </a>
              ) : null}
            </div>
          ) : null}
        </div>
      </section>

      {/* Voucher di bawah kartu profil, selebar halaman. */}
      {hideVouchers ? null : (
        <section className={pv.section}>
          {/* Pemisah hias seperti section lain; jarak garis ke teks 30px. */}
          <div className={pv.divider}>
            <CategoryDivider />
          </div>
          <div className={pv.sectionH}>
            <h3>Voucher</h3>
            {vouchers.length ? <CountBadge count={vouchers.length} /> : null}
          </div>
          {voucherSlot && vouchers.length ? (
            voucherSlot
          ) : vouchers.length ? (
            <ul className={pv.vouchers}>
              {vouchers.map((v) => (
                <li key={v.id}>
                  <span className={pv.vIcon}>
                    <Icon name="ticket" size={16} />
                  </span>
                  <span className={pv.vBody}>
                    <b>{v.title}</b>
                    <small>{voucherBenefit(v)}</small>
                  </span>
                  <small className="num">{v.claimedCount >= v.quota ? "Habis" : `Sisa ${formatNumber(v.quota - v.claimedCount)}`}</small>
                </li>
              ))}
            </ul>
          ) : (
            // Empty state standar. voucherSlot hanya dikirim halaman pengunjung; tanpa itu = pratinjau penjual.
            <EmptyCard compact art="ticket" title={voucherSlot ? "Belum ada voucher" : "Voucher akan tampil di sini"}>
              {voucherSlot
                ? `${business.name} belum membagikan voucher. Cek lagi nanti, ya.`
                : "Voucher Drop yang kamu buat di menu Voucher otomatis muncul di bagian ini."}
            </EmptyCard>
          )}
        </section>
      )}
    </article>
  );
}
