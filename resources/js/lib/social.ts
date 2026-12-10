/**
 * Tautan sosial media bisnis. Penjual boleh menempel tautan lengkap, username,
 * atau nomor biasa; yang disimpan hanya bentuk bakunya (username / nomor 62...),
 * lalu tautan dibentuk ulang saat ditampilkan. Aturan sama dengan CHECK di DB.
 */

export type Parsed = { value: string | null; error?: string };

/** "instagram.com/kopisenja.feb", "@kopisenja.feb", atau "kopisenja.feb" → "kopisenja.feb". */
export function parseInstagram(input: string): Parsed {
  const raw = input.trim();
  if (!raw) return { value: null };
  const fromUrl = raw.match(/instagram\.com\/([^/?#\s]+)/i)?.[1];
  const name = (fromUrl ?? raw).replace(/^@/, "");
  if (!/^[A-Za-z0-9._]{1,30}$/.test(name)) {
    return { value: null, error: "Username Instagram hanya huruf, angka, titik, dan garis bawah (maks. 30)." };
  }
  return { value: name };
}

/** "0812-3456-7890", "+62 812...", "wa.me/62812..." → "628123456789". */
export function parseWhatsapp(input: string): Parsed {
  const raw = input.trim();
  if (!raw) return { value: null };
  const fromUrl = raw.match(/(?:wa\.me\/|phone=)\+?(\d+)/i)?.[1];
  let digits = (fromUrl ?? raw).replace(/\D/g, "");
  if (digits.startsWith("0")) digits = `62${digits.slice(1)}`;
  else if (digits.startsWith("8")) digits = `62${digits}`;
  if (!/^62\d{8,13}$/.test(digits)) {
    return { value: null, error: "Nomor WhatsApp tidak valid. Contoh: 0812 3456 7890 atau wa.me/6281234567890." };
  }
  return { value: digits };
}

export const instagramUrl = (username: string) => `https://instagram.com/${username}`;
export const whatsappUrl = (number: string) => `https://wa.me/${number}`;

/** 6281234567890 → +62 812-3456-7890 */
export function formatWhatsapp(number: string) {
  const local = number.slice(2);
  return `+62 ${local.slice(0, 3)}-${local.slice(3, 7)}-${local.slice(7)}`.replace(/-$/, "");
}
