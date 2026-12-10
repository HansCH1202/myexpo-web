import type { ClaimStatus, Voucher } from "@/lib/types";

/**
 * Voucher Drop siap tampil (App\Http\Controllers\Visitor\VisitorData::vouchers).
 * `mine` hanya berisi klaim milik pengguna yang login; kode orang lain tidak
 * pernah dikirim ke browser. Status waktu dihitung di server.
 */
export type VoucherView = Voucher & {
  business: { slug: string; name: string; standCode: string; color: string; logoUrl: string | null };
  mine: { code: string; status: ClaimStatus } | null;
  notStarted: boolean;
  ended: boolean;
  soldOut: boolean;
};
