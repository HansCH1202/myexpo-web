import { EmptyCard } from "@/components/product/EmptyCard";

/** Voucher Drop kosong (Aktivitas). */
export function VoucherEmpty() {
  return (
    <EmptyCard art="ticket" title="Belum ada voucher aktif" primary={{ label: "Jelajahi produk", icon: "compass", href: "/jelajahi" }}>
      Voucher dari stan peserta muncul di sini saat dibuka. Satu klaim per akun.
    </EmptyCard>
  );
}
