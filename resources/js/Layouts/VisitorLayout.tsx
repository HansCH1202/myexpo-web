import { Link, usePage } from "@inertiajs/react";
import { useEffect } from "react";
import { AppShell } from "@/components/layout/AppShell";
import { AppProviders } from "@/components/layout/AppProviders";
import { HeaderAccount } from "@/components/layout/HeaderAccount";
import { ProductSheetProvider } from "@/components/product/ProductSheet";
import { Icon } from "@/components/ui/Icon";
import { visitorNav } from "@/config/site";
import avatar from "@/components/layout/avatar.module.css";
import styles from "./visitor.module.css";

/** Kerangka area pengunjung: toast, lembar detail produk, navigasi. */
export default function VisitorLayout({ children }: { children: React.ReactNode }) {
  useAlwaysLight();
  const role = usePage().props.auth.user?.role;

  // Panitia (admin/koordinator) membuka halaman pengunjung hanya untuk pratinjau (tombol
  // "Lihat" di admin): tanpa menu pengunjung, dengan tombol kembali ke admin.
  if (role === "admin" || role === "coordinator") {
    return (
      <AppProviders>
        <ProductSheetProvider>
          <div className={styles.preview}>
            <header className={styles.previewBar}>
              <Link href="/admin" className={styles.previewBack}>
                <Icon name="left" size={16} />
                Kembali
              </Link>
              <span className={styles.previewLabel}>Pratinjau tampilan pengunjung</span>
            </header>
            <main className={styles.previewMain}>{children}</main>
          </div>
        </ProductSheetProvider>
      </AppProviders>
    );
  }

  return (
    <AppProviders>
      <ProductSheetProvider>
        <AppShell nav={visitorNav} rootHref="/" actions={<HeaderAccount />} navFooter={<SidebarAccount />} floating>
          {children}
        </AppShell>
      </ProductSheetProvider>
    </AppProviders>
  );
}

/**
 * Bagian bawah menu samping (layar lebar): tombol pindai QR + kartu akun (atau ajakan masuk).
 * Menggantikan tombol di top bar, yang disembunyikan di layar lebar.
 */
function SidebarAccount() {
  const user = usePage().props.auth.user;
  const name = user?.displayName || user?.username;

  return (
    <>
      {/* Kartu ajakan Passport (gaya kartu promo): ikon, judul, penjelasan, tombol putih. */}
      <div className={styles.promo}>
        <div className={styles.promoHead}>
          <span className={styles.promoIc} aria-hidden="true">
            <Icon name="scan" size={18} />
          </span>
          <span>
            <small>Expo Passport</small>
            <b>Kumpulkan stamp</b>
          </span>
        </div>
        <p>Satu stan, satu stamp.</p>
        <Link href="/pindai" className={styles.scan}>
          Pindai QR check-in
        </Link>
      </div>
      {user ? (
        <Link href="/akun" className={styles.card}>
          <span className={`${styles.av} ${avatar.box}`} aria-hidden="true">
            {name?.[0]?.toUpperCase()}
          </span>
          <span className={styles.who}>
            <b>{name}</b>
            <small>@{user.username}</small>
          </span>
          <Chevron />
        </Link>
      ) : (
        <Link href="/masuk" className={styles.card}>
          <span className={`${styles.av} ${styles.avGuest}`} aria-hidden="true">
            <Icon name="user" size={16} />
          </span>
          <span className={styles.who}>
            <b>Masuk</b>
            <small>Simpan wishlist & klaim voucher</small>
          </span>
          <Chevron />
        </Link>
      )}
    </>
  );
}

function Chevron() {
  return (
    <svg className={styles.chev} width="16" height="16" viewBox="0 0 24 24" aria-hidden="true">
      <path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

/** Area pengunjung selalu tampil terang, walau perangkat memakai mode gelap. */
function useAlwaysLight() {
  useEffect(() => {
    const root = document.documentElement;
    root.dataset.theme = "light";
    return () => {
      delete root.dataset.theme;
    };
  }, []);
}
