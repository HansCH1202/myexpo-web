import type { StandStatus } from "@/lib/types";
import { Pill } from "@/components/ui/Controls";

export const standStatusLabel: Record<StandStatus, { label: string; color: string }> = {
  open: { label: "Buka", color: "up" },
  low: { label: "Stok terbatas", color: "orange" },
  out: { label: "Habis", color: "down" },
  closed: { label: "Tidak buka hari ini", color: "muted" },
};

/** Status stan. Selalu berupa teks + warna, tidak hanya warna (aksesibilitas). */
export function StatusPill({ status }: { status: StandStatus }) {
  const s = standStatusLabel[status];
  return (
    <Pill color={s.color} dot>
      {s.label}
    </Pill>
  );
}
