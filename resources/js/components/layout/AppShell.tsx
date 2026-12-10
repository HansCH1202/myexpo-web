import { Link } from "@inertiajs/react";
import type { NavItem } from "@/config/site";
import { site } from "@/config/site";
import { AppNav } from "./AppNav";
import styles from "./AppShell.module.css";

/**
 * Kerangka halaman yang dipakai bersama oleh area pengunjung, penjual, dan admin.
 * Isi header kanan (mis. tombol akun) dikirim lewat `actions`.
 */
export function AppShell({
  children,
  nav,
  rootHref,
  areaLabel,
  actions,
  navFooter,
  floating = false,
}: {
  children: React.ReactNode;
  nav: NavItem[];
  rootHref: string;
  areaLabel?: string;
  actions?: React.ReactNode;
  /** Konten di bagian bawah menu samping (hanya layar lebar). */
  navFooter?: React.ReactNode;
  /**
   * Layar lebar (≥1024px): top bar disembunyikan, menu samping mengambang (tidak menempel tepi)
   * dan memuat logo di atas. HP tidak berubah. Saat ini dipakai area pengunjung.
   */
  floating?: boolean;
}) {
  const brand = (
    <Link href={rootHref} className={styles.brand}>
      <span className={styles.logo} aria-hidden="true">
        M
      </span>
      {site.name}
      {areaLabel ? <small className={styles.area}>{areaLabel}</small> : null}
    </Link>
  );

  return (
    <div className={[styles.shell, floating && styles.floating].filter(Boolean).join(" ")}>
      <header className={styles.header}>
        {brand}
        {actions ? <div className={styles.actions}>{actions}</div> : null}
      </header>
      <AppNav
        items={nav}
        rootHref={rootHref}
        label={areaLabel ? `Menu ${areaLabel}` : "Menu utama"}
        footer={navFooter}
        header={floating ? brand : undefined}
        floating={floating}
      />
      <main className={styles.main}>{children}</main>
    </div>
  );
}
