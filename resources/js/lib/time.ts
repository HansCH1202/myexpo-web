import { site } from "@/config/site";

/**
 * Semua batas "hari ini" di MyExpo memakai zona Asia/Jakarta, bukan jam di HP
 * pengunjung. Database memakai fungsi `public.jakarta_today()` dengan aturan
 * yang sama; fungsi di sini hanya untuk tampilan.
 */
export function jakartaDate(date: Date = new Date()): string {
  // Format en-CA menghasilkan YYYY-MM-DD.
  return new Intl.DateTimeFormat("en-CA", { timeZone: site.timeZone }).format(date);
}

export function formatTime(date: Date | string): string {
  return new Intl.DateTimeFormat(site.locale, {
    timeZone: site.timeZone,
    hour: "2-digit",
    minute: "2-digit",
  }).format(new Date(date));
}

export function formatDate(date: Date | string): string {
  return new Intl.DateTimeFormat(site.locale, {
    timeZone: site.timeZone,
    day: "numeric",
    month: "long",
    year: "numeric",
  }).format(new Date(date));
}
