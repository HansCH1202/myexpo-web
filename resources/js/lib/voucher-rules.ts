import { formatRupiah } from "@/lib/format";
import type { Voucher } from "@/lib/types";

/**
 * Hitung potongan voucher untuk subtotal tertentu.
 * Rumus sama dengan fungsi `record_sale` di database:
 * - percent: subtotal × persen (dibulatkan ke bawah), dibatasi max_discount
 * - amount : potongan rupiah, tidak melebihi subtotal
 * - other  : manfaat non-uang, potongan 0
 */
export function computeDiscount(v: Pick<Voucher, "discountType" | "discountValue" | "maxDiscount">, subtotal: number) {
  if (v.discountType === "percent") {
    return Math.min(Math.floor((subtotal * v.discountValue) / 100), v.maxDiscount ?? subtotal);
  }
  if (v.discountType === "amount") return Math.min(v.discountValue, subtotal);
  return 0;
}

/** Teks manfaat voucher, mis. "Diskon 20%, maks. Rp10.000". */
export function voucherBenefit(v: Pick<Voucher, "discountType" | "discountValue" | "maxDiscount">): string {
  if (v.discountType === "percent")
    return `Diskon ${v.discountValue}%${v.maxDiscount ? `, maks. ${formatRupiah(v.maxDiscount)}` : ""}`;
  if (v.discountType === "amount") return `Potongan ${formatRupiah(v.discountValue)}`;
  return "Manfaat khusus dari penjual";
}
