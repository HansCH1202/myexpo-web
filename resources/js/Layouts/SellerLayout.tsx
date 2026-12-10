import { AppShell } from "@/components/layout/AppShell";
import { AppProviders } from "@/components/layout/AppProviders";
import { useAlwaysLight } from "@/components/layout/useAlwaysLight";
import { sellerNav } from "@/config/site";
import { SellerHeaderActions, SellerSidebarFooter } from "@/Pages/Penjual/parts/SellerSidebar";
import s from "@/Pages/Penjual/parts/seller.module.css";

/**
 * Kerangka area penjual.
 * Akses SUDAH dicek di server (middleware role:seller + controller), bukan di sini.
 * Tampilan sama dengan area pengunjung: menu samping mengambang, latar putih, selalu mode terang.
 */
export default function SellerLayout({ children }: { children: React.ReactNode }) {
  useAlwaysLight();
  return (
    <AppProviders>
      <AppShell
        nav={sellerNav}
        rootHref="/penjual"
        areaLabel="Penjual"
        navFooter={<SellerSidebarFooter />}
        actions={<SellerHeaderActions />}
        floating
      >
        <div className={s.page}>{children}</div>
      </AppShell>
    </AppProviders>
  );
}
