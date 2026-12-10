/**
 * ImagePicker menghasilkan data URL (sudah diperkecil di browser). Saat dikirim
 * ke server, data URL diubah jadi File; server tetap memeriksa isi file.
 * Nilai yang berupa URL biasa = gambar lama yang tidak diubah (tidak dikirim).
 */
export function imageField(
  name: string,
  value: string | null,
  original: string | null,
): Record<string, File | boolean> {
  if (value && value.startsWith("data:")) return { [name]: dataUrlToFile(value, name) };
  if (!value && original) return { [`remove_${name}`]: true };
  return {};
}

function dataUrlToFile(dataUrl: string, name: string): File {
  const [head, body] = dataUrl.split(",");
  const type = head.match(/data:([^;]+)/)?.[1] ?? "image/jpeg";
  const bin = atob(body);
  const bytes = new Uint8Array(bin.length);
  for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
  return new File([bytes], `${name}.${type === "image/png" ? "png" : "jpg"}`, { type });
}

/** Pesan galat validasi pertama (untuk toast). */
export function firstError(errors: Record<string, string>): string | null {
  return Object.values(errors)[0] ?? null;
}
