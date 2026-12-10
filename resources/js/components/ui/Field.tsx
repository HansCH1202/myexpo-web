import { useId } from "react";
import form from "./form.module.css";

export { form };

/**
 * Label + kontrol + petunjuk. `children` menerima id agar label terhubung ke input.
 * `aside`: keterangan singkat sejajar di pojok kanan label (mis. "Opsional").
 */
export function Field({
  label,
  hint,
  aside,
  children,
}: {
  label: string;
  hint?: React.ReactNode;
  aside?: React.ReactNode;
  children: (id: string) => React.ReactNode;
}) {
  const id = useId();
  return (
    <div className={form.field}>
      {aside ? (
        <div className={form.labelRow}>
          <label htmlFor={id} className={form.label}>
            {label}
          </label>
          <span className={form.hint}>{aside}</span>
        </div>
      ) : (
        <label htmlFor={id} className={form.label}>
          {label}
        </label>
      )}
      {children(id)}
      {hint ? <span className={form.hint}>{hint}</span> : null}
    </div>
  );
}

/** Angka rupiah dari input teks (mengabaikan titik/pemisah ribuan). */
export function parseRupiah(value: string): number {
  const n = Number(value.replace(/[^\d]/g, ""));
  return Number.isFinite(n) ? n : 0;
}
