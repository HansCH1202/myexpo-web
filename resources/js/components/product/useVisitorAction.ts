import { router, usePage } from "@inertiajs/react";
import { useCallback, useState } from "react";
import { useToast } from "@/components/ui/Toast";

/**
 * Kirim aksi pengunjung (upvote, wishlist, klaim, polling) ke server.
 * Tamu diarahkan ke halaman masuk. Server tetap memeriksa login, peran, dan
 * aturan database; hasil/galat tampil sebagai toast dari pesan server.
 */
export function useVisitorAction() {
  const user = usePage().props.auth.user;
  const toast = useToast();
  const [busy, setBusy] = useState(false);

  const run = useCallback(
    (method: "post" | "delete", url: string, data: Record<string, string> = {}) => {
      if (!user) {
        toast("Masuk dulu untuk melanjutkan", "user");
        // Setelah masuk/daftar, kembali ke halaman ini (server hanya menerima path situs sendiri).
        router.visit(`/masuk?kembali=${encodeURIComponent(window.location.pathname + window.location.search)}`);
        return;
      }
      if (busy) return;
      const options = {
        preserveScroll: true,
        preserveState: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
      };
      if (method === "post") router.post(url, data, options);
      else router.delete(url, options);
    },
    [user, busy, toast],
  );

  return { run, busy };
}
