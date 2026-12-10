
import { useId, useRef } from "react";
import { cx, ui } from "./Controls";
import { Icon } from "./Icon";
import { useToast } from "./Toast";
import p from "./imagePicker.module.css";

const MAX_BYTES = 5 * 1024 * 1024;

/**
 * Perkecil + potong tengah gambar di browser sebelum disimpan, supaya ringan.
 * Mode demo: hasilnya data URL di localStorage. Setelah DB tersambung, hasil
 * yang sama diunggah ke Storage `media/<business_id>/` (logo, banner, foto produk).
 */
/**
 * Kanvas berlatar putih. Hasil disimpan sebagai JPEG yang tidak punya transparansi: tanpa latar
 * putih, bagian transparan logo PNG berubah hitam.
 */
function whiteCanvas(width: number, height: number): [HTMLCanvasElement, CanvasRenderingContext2D] {
  const canvas = document.createElement("canvas");
  canvas.width = width;
  canvas.height = height;
  const ctx = canvas.getContext("2d")!;
  ctx.fillStyle = "#fff";
  ctx.fillRect(0, 0, width, height);
  return [canvas, ctx];
}

async function resize(file: File, width: number, height: number, crop: boolean): Promise<string> {
  // Ikuti orientasi EXIF foto HP (foto tegak tidak tampil miring).
  const bitmap = await createImageBitmap(file, { imageOrientation: "from-image" });
  if (!crop) {
    // Gambar (hampir) persegi dipotong sedikit jadi 4:3 supaya tidak terlalu tinggi.
    const ratio = bitmap.width / bitmap.height;
    if (ratio >= 0.8 && ratio < 1.3) {
      const sh = bitmap.width * 0.75 > bitmap.height ? bitmap.height : bitmap.width * 0.75;
      const sw = sh / 0.75;
      const w = Math.min(width, Math.round(sw));
      const h = Math.round(w * 0.75);
      const [canvas, ctx] = whiteCanvas(w, h);
      ctx.drawImage(bitmap, (bitmap.width - sw) / 2, (bitmap.height - sh) / 2, sw, sh, 0, 0, w, h);
      bitmap.close();
      return canvas.toDataURL("image/jpeg", 0.82);
    }
    // Selain itu: rasio asli dipertahankan, hanya diperkecil agar muat dalam batas.
    const k = Math.min(1, width / bitmap.width, height / bitmap.height);
    const [canvas, ctx] = whiteCanvas(Math.round(bitmap.width * k), Math.round(bitmap.height * k));
    ctx.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();
    return canvas.toDataURL("image/jpeg", 0.82);
  }
  const scale = Math.max(width / bitmap.width, height / bitmap.height);
  const sw = width / scale;
  const sh = height / scale;
  const [canvas, ctx] = whiteCanvas(width, height);
  ctx.drawImage(bitmap, (bitmap.width - sw) / 2, (bitmap.height - sh) / 2, sw, sh, 0, 0, width, height);
  bitmap.close();
  return canvas.toDataURL("image/jpeg", 0.82);
}

export function ImagePicker({
  label,
  value,
  onChange,
  shape,
}: {
  label: string;
  value: string | null;
  onChange: (url: string | null) => void;
  /** Ukuran hasil potong: avatar 320×320, banner 1200×400 (3:1), produk 800×600 (4:3), postingan: rasio asli, maks. 1200 px (tidak dipotong). */
  shape: "avatar" | "banner" | "product" | "post";
}) {
  const id = useId();
  const input = useRef<HTMLInputElement>(null);
  const toast = useToast();
  const [w, h] =
    shape === "avatar" ? [320, 320] : shape === "banner" ? [1200, 400] : shape === "post" ? [1200, 1200] : [800, 600];

  return (
    <div className={p.picker}>
        <div className={p.thumb}>
          {value ? (
            // eslint-disable-next-line @next/next/no-img-element -- data URL lokal, bukan aset yang dioptimasi
            <img src={value} alt="" />
          ) : (
            <Icon name="image" size={18} />
          )}
        </div>
        <div className={p.pickerBody}>
          <label htmlFor={id}>{label}</label>
          <span>JPG, PNG, WebP · maks. 5 MB</span>
        </div>
        {value ? (
          <button
            type="button"
            className={cx(ui.btn, ui.sm, p.iconBtn)}
            aria-label={`Hapus ${label.toLowerCase()}`}
            onClick={() => onChange(null)}
          >
            <Icon name="x" size={14} />
          </button>
        ) : null}
        <button type="button" className={cx(ui.btn, ui.sm)} onClick={() => input.current?.click()}>
          {value ? "Ganti" : "Unggah"}
        </button>
      <input
        ref={input}
        id={id}
        type="file"
        accept="image/jpeg,image/png,image/webp"
        className={p.file}
        onChange={async (e) => {
          const file = e.target.files?.[0];
          e.target.value = "";
          if (!file) return;
          if (!file.type.startsWith("image/")) return toast("File harus berupa gambar (JPG, PNG, atau WebP).");
          if (file.size > MAX_BYTES) return toast("Ukuran gambar maksimal 5 MB.");
          try {
            onChange(await resize(file, w, h, shape !== "post"));
          } catch {
            toast("Gambar tidak bisa dibaca. Coba file lain.");
          }
        }}
      />
    </div>
  );
}
