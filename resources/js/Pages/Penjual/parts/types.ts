import type { StandStatus } from "@/lib/types";

/** Ringkasan bisnis untuk sidebar penjual (dikirim di setiap halaman penjual). */
export type SellerBusiness = {
  name: string;
  standCode: string;
  zone: string;
  logoUrl: string | null;
  standStatus: StandStatus;
  standStatusUpdatedAt: string;
  color: string;
};

export type SellerEvent = { day: number | null; length: number };

export type SellerPageProps = { sellerBusiness?: SellerBusiness; sellerEvent?: SellerEvent };
