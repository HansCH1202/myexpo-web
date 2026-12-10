import { StickerTag } from "@/components/product/StickerTag";
import type { Voucher } from "@/lib/types";
import s from "./seller.module.css";

type Status = { label: string; color: string; rank: number };

/** Status voucher untuk penjual (dipakai di Dashboard dan halaman Voucher supaya sama). */
export function voucherStatus(v: Pick<Voucher, "isActive" | "claimedCount" | "quota" | "claimStartsAt" | "claimEndsAt">): Status {
  const now = Date.now();
  if (!v.isActive) return { label: "Nonaktif", color: "muted", rank: 4 };
  if (v.claimedCount >= v.quota) return { label: "Kuota habis", color: "orange", rank: 2 };
  if (now > new Date(v.claimEndsAt).getTime()) return { label: "Selesai", color: "muted", rank: 3 };
  if (now < new Date(v.claimStartsAt).getTime()) return { label: "Terjadwal", color: "blue", rank: 1 };
  return { label: "Aktif", color: "green", rank: 0 };
}

/** Label status voucher: gaya label biasa + titik warna di kiri teks. */
export function VoucherStatusTag({ status }: { status: Status }) {
  return (
    <StickerTag color={status.color}>
      <i className={s.statusDot} aria-hidden="true" />
      {status.label}
    </StickerTag>
  );
}
