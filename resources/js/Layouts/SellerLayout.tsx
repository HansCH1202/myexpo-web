import { useEffect } from "react";
import { AppShell } from "@/components/layout/AppShell";
import { AppProviders } from "@/components/layout/AppProviders";
import { useAlwaysLight } from "@/components/layout/useAlwaysLight";
import { sellerNav } from "@/config/site";
import { SellerHeaderActions, SellerSidebarFooter } from "@/Pages/Penjual/parts/SellerSidebar";
import s from "@/Pages/Penjual/parts/seller.module.css";

/**
 * Kerangka area penjual. Pemilik: sesi penjual.
 * Akses SUDAH dicek di server (middleware role:seller + controller), bukan di sini.
 * Tampilan sama dengan area pengunjung: menu samping mengambang, latar putih, selalu mode terang.
 */
export default function SellerLayout({ children }: { children: React.ReactNode }) {
  useAlwaysLight();
  useNoInputZoom();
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

/**
 * Teks isian penjual di HP 12px; iPhone otomatis zoom saat mengetik di isian < 16px.
 * maximum-scale=1 mencegahnya (iPhone tetap bisa dicubit untuk zoom). Dikembalikan saat keluar area penjual.
 */
function useNoInputZoom() {
  useEffect(() => {
    const meta = document.querySelector<HTMLMetaElement>('meta[name="viewport"]');
    if (!meta) return;
    // Tanpa kunci sementara dari resetZoomOnNavigate (lib/resetZoom.ts).
    const base = meta.content.replace(/,\s*maximum-scale=[\d.]+/g, "");
    meta.content = `${base}, maximum-scale=1.0`;
    return () => {
      meta.content = base;
    };
  }, []);
}
