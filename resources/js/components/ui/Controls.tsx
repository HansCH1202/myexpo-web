
import ui from "./ui.module.css";

export { ui };

/** Gabungkan nama kelas, abaikan nilai kosong. */
export function cx(...classes: (string | false | null | undefined)[]) {
  return classes.filter(Boolean).join(" ");
}

/** Warna token dari nama kategori/status, untuk variabel CSS --c. */
export const tone = (color: string) => ({ "--c": `var(--${color})` }) as React.CSSProperties;

export function Pill({ color, dot, children }: { color?: string; dot?: boolean; children: React.ReactNode }) {
  return (
    <span className={ui.pill} style={color ? tone(color) : undefined}>
      {dot ? <span className={ui.dot} /> : null}
      {children}
    </span>
  );
}

export function Tabs<T extends string>({
  value,
  options,
  onChange,
  label,
  size,
  fillMobile = false,
}: {
  value: T;
  options: { value: T; label: string; disabled?: boolean; title?: string }[];
  onChange: (v: T) => void;
  label: string;
  size?: "sm";
  /** Di HP, wadah tab selebar layar dan tiap opsi berbagi lebar sama. */
  fillMobile?: boolean;
}) {
  return (
    <div className={cx(ui.tabs, size === "sm" && ui.tabsSm, fillMobile && ui.tabsFill)} role="tablist" aria-label={label}>
      {options.map((o) => (
        <button
          key={o.value}
          type="button"
          role="tab"
          disabled={o.disabled}
          title={o.title}
          aria-selected={value === o.value}
          className={cx(ui.tab, value === o.value && ui.tabOn)}
          onClick={() => onChange(o.value)}
        >
          {o.label}
        </button>
      ))}
    </div>
  );
}

export function Chips<T extends string | number | null>({
  value,
  options,
  onChange,
  label,
}: {
  value: T;
  options: { value: T; label: string; color?: string }[];
  onChange: (v: T) => void;
  label: string;
}) {
  return (
    <div className={ui.chips} role="group" aria-label={label}>
      {options.map((o) => (
        <button
          key={String(o.value)}
          type="button"
          aria-pressed={value === o.value}
          className={cx(ui.chip, value === o.value && ui.chipOn)}
          style={o.color ? tone(o.color) : undefined}
          onClick={() => onChange(o.value)}
        >
          {o.color ? <i /> : null}
          {o.label}
        </button>
      ))}
    </div>
  );
}

export function QuotaBar({ value, max, color }: { value: number; max: number; color?: string }) {
  const pct = max > 0 ? Math.min(value / max, 1) * 100 : 0;
  return (
    <div className={ui.qbar} style={color ? tone(color) : undefined} role="presentation">
      <span style={{ width: `${pct}%` }} />
    </div>
  );
}
