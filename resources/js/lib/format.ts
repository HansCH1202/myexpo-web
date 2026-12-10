import { site } from "@/config/site";

export function formatNumber(n: number): string {
  return n.toLocaleString(site.locale);
}

/** Harga disimpan sebagai bilangan bulat rupiah (tanpa desimal). */
export function formatRupiah(n: number): string {
  return "Rp" + formatNumber(n);
}

/** Link demo yang aman untuk href (server sudah mewajibkan https; dicek lagi di sini). */
export function safeDemoUrl(url: string | null | undefined): string | null {
  return url && url.startsWith("https://") ? url : null;
}

/** Nama domain untuk label link demo, mis. "myexpo.id". */
export function demoHost(url: string): string {
  try {
    return new URL(url).host.replace(/^www\./, "");
  } catch {
    return url;
  }
}
