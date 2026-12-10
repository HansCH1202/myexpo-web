import { Link, usePage } from "@inertiajs/react";
import { AppShell } from "@/components/layout/AppShell";
import { AppProviders } from "@/components/layout/AppProviders";
import { HeaderLogout } from "@/components/layout/HeaderAccount";
import { useAlwaysLight } from "@/components/layout/useAlwaysLight";
import avatar from "@/components/layout/avatar.module.css";
import { cx, ui } from "@/components/ui/Controls";
import { adminNav } from "@/config/site";
import styles from "./visitor.module.css";

/**
 * Kerangka area admin & koordinator.
 * Akses SUDAH dicek di server (middleware role:admin,coordinator + controller), bukan di sini.
 * Tampilan sama dengan area penjual: menu samping mengambang, selalu mode terang.
 */
export default function AdminLayout({ children }: { children: React.ReactNode }) {
  useAlwaysLight();
  return (
    <AppProviders>
      <AppShell nav={adminNav} rootHref="/admin" areaLabel="Admin" actions={<HeaderLogout />} navFooter={<AdminSidebarFooter />} floating>
        {children}
      </AppShell>
    </AppProviders>
  );
}

/**
 * Bagian bawah menu samping (layar lebar, tanpa top bar): kartu akun + tombol Keluar.
 * Di HP, akun & Keluar tetap di top bar.
 */
function AdminSidebarFooter() {
  const user = usePage().props.auth.user;
  if (!user) return null;
  const name = user.displayName || user.username;

  return (
    <>
      <Link href="/akun/password" className={styles.card} title="Akun &amp; ganti password">
        <span className={`${styles.av} ${avatar.box}`} aria-hidden="true">
          {name[0]?.toUpperCase()}
        </span>
        <span className={styles.who}>
          <b>{name}</b>
          <small>{user.role === "coordinator" ? "Koordinator" : "Admin"}</small>
        </span>
      </Link>
      <Link href="/keluar" method="post" as="button" className={cx(ui.btn)}>
        Keluar
      </Link>
    </>
  );
}
