
import { useEffect, useId, useRef, useState } from "react";
import { cx } from "./Controls";
import type { IconName } from "@/config/site";
import { Icon } from "./Icon";
import styles from "./select.module.css";

export type SelectOption<T extends string | number> = {
  value: T;
  label: string;
  color?: string;
  /** Ikon di depan label (berwarna `color` bila ada); menggantikan titik warna. */
  icon?: IconName;
};

/** Ikon pilihan (berwarna kategori) atau titik warna. */
function Mark({ option }: { option: { color?: string; icon?: IconName } }) {
  if (option.icon) {
    return (
      <span className={styles.icon} style={option.color ? ({ "--c": `var(--${option.color})` } as React.CSSProperties) : undefined}>
        <Icon name={option.icon} size={15} />
      </span>
    );
  }
  return option.color ? <span className={styles.dot} style={{ background: `var(--${option.color})` }} /> : null;
}

/**
 * Dropdown dengan daftar pilihan yang melayang di atas konten (tidak mendorong
 * tata letak di bawahnya). Bisa dipakai dengan keyboard: panah, Enter, Escape.
 */
export function Select<T extends string | number>({
  id,
  value,
  options,
  onChange,
  placeholder = "Pilih",
  className,
}: {
  id?: string;
  value: T | null;
  options: SelectOption<T>[];
  onChange: (value: T) => void;
  placeholder?: string;
  className?: string;
}) {
  const listId = useId();
  const root = useRef<HTMLDivElement>(null);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const selected = options.find((o) => o.value === value);

  useEffect(() => {
    if (!open) return;
    const close = (e: PointerEvent) => {
      if (!root.current?.contains(e.target as Node)) setOpen(false);
    };
    document.addEventListener("pointerdown", close);
    return () => document.removeEventListener("pointerdown", close);
  }, [open]);

  const show = () => {
    setActive(Math.max(0, options.findIndex((o) => o.value === value)));
    setOpen(true);
  };
  const pick = (i: number) => {
    onChange(options[i].value);
    setOpen(false);
  };

  return (
    <div ref={root} className={styles.root}>
      <button
        id={id}
        type="button"
        className={cx(styles.trigger, open && styles.open, className)}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-controls={listId}
        onClick={() => (open ? setOpen(false) : show())}
        onKeyDown={(e) => {
          if (e.key === "Escape") return setOpen(false);
          if (e.key === "ArrowDown" || e.key === "ArrowUp") {
            e.preventDefault();
            if (!open) return show();
            const step = e.key === "ArrowDown" ? 1 : -1;
            setActive((i) => (i + step + options.length) % options.length);
          }
          if (open && (e.key === "Enter" || e.key === " ")) {
            e.preventDefault();
            pick(active);
          }
        }}
      >
        {selected ? <Mark option={selected} /> : null}
        <span className={styles.value}>{selected ? selected.label : placeholder}</span>
        <Icon name="down" size={16} />
      </button>
      {open ? (
        <ul id={listId} role="listbox" className={styles.menu} aria-activedescendant={`${listId}-${active}`}>
          {options.map((o, i) => (
            <li
              key={String(o.value)}
              id={`${listId}-${i}`}
              role="option"
              aria-selected={o.value === value}
              className={cx(styles.option, i === active && styles.active)}
              onPointerEnter={() => setActive(i)}
              onClick={() => pick(i)}
            >
              <Mark option={o} />
              {o.label}
              {o.value === value ? (
                <span className={styles.check}>
                  <Icon name="check" size={15} />
                </span>
              ) : null}
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}
