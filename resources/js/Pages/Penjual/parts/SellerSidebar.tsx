import { Link, router, usePage } from "@inertiajs/react";
import { standStatusLabel } from "@/components/business/StatusPill";
import { cx } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import type { StandStatus } from "@/lib/types";
import type { SellerPageProps } from "./types";
import styles from "./sidebar.module.css";

/** Pilihan di panel: Buka / Habis saja. Status "Terbatas" lama (bila ada) tampil tanpa pilihan aktif. */
const statuses: StandStatus[] = ["open", "out"];
const statusColor = { open: "green", low: "orange", out: "down", closed: "muted" } as const;

/** Tombol cepat status stan (Buka / Terbatas / Habis). Disimpan di server. */
export function StandStatusControl({ compact = false, header = false }: { compact?: boolean; header?: boolean }) {
  const business = usePage<SellerPageProps>().props.sellerBusiness;
  if (!business) return null;

  return (
    <div className={cx(styles.stand, compact && styles.compact, header && styles.headerStand)}>
      <div className={styles.seg} role="group" aria-label="Ubah status stan">
        {statuses.map((x) => (
          <button
            key={x}
            type="button"
            aria-pressed={business.standStatus === x}
            className={business.standStatus === x ? styles.on : undefined}
            style={{ "--c": `var(--${statusColor[x]})` } as React.CSSProperties}
            onClick={() => router.patch("/penjual/status", { stand_status: x }, { preserveScroll: true })}
          >
            <span className={styles.dot} style={{ background: `var(--${statusColor[x]})` }} />
            {x === "low" ? "Terbatas" : standStatusLabel[x].label}
          </button>
        ))}
      </div>
    </div>
  );
}

/** Bagian bawah sidebar penjual: status stan + kartu akun bisnis. */
export function SellerSidebarFooter() {
  const business = usePage<SellerPageProps>().props.sellerBusiness;
  if (!business) return null;

  return (
    <>
      {/* Kartu QR check-in (gaya kartu ajakan Passport di sidebar pengunjung). */}
      <div className={styles.promo}>
        <div className={styles.promoHead}>
          <span className={styles.promoIc} aria-hidden="true">
            <Icon name="scan" size={18} />
          </span>
          <b>QR Check-in Stan</b>
        </div>
        <Link href="/penjual/qr" className={styles.scan}>
          Buka QR stan
        </Link>
      </div>
      <StandStatusControl />
      <SellerAccountCard />
    </>
  );
}

/** Kartu akun bisnis (logo, nama, stan). Dibuka: halaman akun (ganti password, keluar). */
export function SellerAccountCard({ className }: { className?: string }) {
  const business = usePage<SellerPageProps>().props.sellerBusiness;
  if (!business) return null;

  return (
    <Link href="/akun/password" className={cx(styles.account, className)} title="Akun &amp; ganti password">
      <span className={styles.av} style={{ background: `var(--${business.color})` }} aria-hidden="true">
        {business.logoUrl ? <img src={business.logoUrl} alt="" /> : business.name.slice(0, 2).toUpperCase()}
      </span>
      <span className={styles.who}>
        <b>{business.name}</b>
        <small>
          Stan {business.standCode || "belum diatur"}
          {business.zone ? ` — Pulau ${business.zone}` : ""}
        </small>
      </span>
    </Link>
  );
}

/** Header penjual di bawah 1024px (tanpa sidebar): tab Buka/Habis + kartu akun bisnis. */
export function SellerHeaderActions() {
  return (
    <>
      <StandStatusControl header />
      <SellerAccountCard className={styles.headerAccount} />
    </>
  );
}
