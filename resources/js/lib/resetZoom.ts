import { router } from "@inertiajs/react";

/**
 * iPhone memperbesar layar saat mengetik di isian, dan zoom itu terbawa ke halaman berikutnya
 * karena Inertia tidak memuat ulang halaman (mis. setelah login, Beranda tampil ter-zoom).
 * Setiap pindah halaman: kunci skala sebentar (iPhone kembali ke 100%), lalu lepas lagi
 * supaya pengguna tetap bisa mencubit untuk zoom.
 */
export function resetZoomOnNavigate() {
  if (typeof document === "undefined") return;
  router.on("navigate", () => {
    const meta = document.querySelector<HTMLMetaElement>('meta[name="viewport"]');
    if (!meta || meta.content.includes("maximum-scale")) return;
    const original = meta.content;
    meta.content = `${original}, maximum-scale=1`;
    window.setTimeout(() => {
      // Hanya dikembalikan bila belum diubah pihak lain (mis. SellerLayout).
      if (meta.content === `${original}, maximum-scale=1`) meta.content = original;
    }, 300);
  });
}
