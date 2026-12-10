
import { useCallback, useEffect, useId, useLayoutEffect, useRef, useState } from "react";
import { jakartaDate } from "@/lib/time";
import { cx, ui } from "./Controls";
import { Icon } from "./Icon";
import styles from "./dateTimePicker.module.css";

/**
 * Pemilih tanggal + jam bergaya MyExpo (pengganti datetime-local bawaan browser).
 * Nilai berformat "YYYY-MM-DDTHH:mm" dalam WIB, sama seperti datetime-local.
 * Kalender melayang di atas konten (position: fixed) supaya tidak terpotong
 * dialog, dan pindah ke atas bila ruang di bawah tidak cukup.
 */

const WEEKDAYS = ["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"];
const pad = (n: number) => String(n).padStart(2, "0");
const utc = (y: number, m: number, d: number) => new Date(Date.UTC(y, m, d));

function parse(value: string) {
  const [date = "", time = "00:00"] = value.split("T");
  const [y, m, d] = date.split("-").map(Number);
  const [hh, mm] = time.split(":").map(Number);
  return { y, m: m - 1, d, hh: hh || 0, mm: mm || 0 };
}

function label(value: string) {
  if (!value) return "";
  const { y, m, d, hh, mm } = parse(value);
  const day = new Intl.DateTimeFormat("id-ID", {
    weekday: "short",
    day: "numeric",
    month: "short",
    year: "numeric",
    timeZone: "UTC",
  }).format(utc(y, m, d));
  return `${day} · ${pad(hh)}.${pad(mm)}`;
}

/** "14.30", "14:30", "1430", "9" → [14, 30]; null bila bukan jam yang sah. */
function parseTime(text: string): [number, number] | null {
  const t = text.trim().replace(/[:.,\s]/g, "");
  if (!/^\d{1,4}$/.test(t)) return null;
  const [h, m] = t.length <= 2 ? [Number(t), 0] : [Number(t.slice(0, -2)), Number(t.slice(-2))];
  return h <= 23 && m <= 59 ? [h, m] : null;
}

/** Jam diketik bebas (mis. 14.30); dirapikan saat kolom ditinggalkan atau Enter. */
function TimeInput({
  id,
  hh,
  mm,
  onChange,
}: {
  id: string;
  hh: number;
  mm: number;
  onChange: (hh: number, mm: number) => void;
}) {
  const shown = `${pad(hh)}.${pad(mm)}`;
  const [text, setText] = useState(shown);
  const [error, setError] = useState(false);
  const [prev, setPrev] = useState(shown);
  if (prev !== shown) {
    setPrev(shown);
    setText(shown);
  }
  const commit = () => {
    const t = parseTime(text);
    if (!t) return setError(true);
    setError(false);
    onChange(t[0], t[1]);
    setText(`${pad(t[0])}.${pad(t[1])}`);
  };
  return (
    <input
      id={id}
      className={cx(styles.timeInput, "num", error && styles.timeErr)}
      inputMode="numeric"
      value={text}
      maxLength={5}
      placeholder="14.30"
      aria-invalid={error}
      onChange={(e) => {
        setText(e.target.value);
        setError(false);
      }}
      onBlur={commit}
      onKeyDown={(e) => {
        if (e.key === "Enter") {
          e.preventDefault();
          commit();
        }
      }}
    />
  );
}

export function DateTimePicker({
  id,
  value,
  onChange,
  disabled,
  className,
}: {
  id?: string;
  value: string;
  onChange: (value: string) => void;
  disabled?: boolean;
  className?: string;
}) {
  const popId = useId();
  const trigger = useRef<HTMLButtonElement>(null);
  const pop = useRef<HTMLDivElement>(null);
  const [open, setOpen] = useState(false);
  const [pos, setPos] = useState<{ top: number; left: number; width: number } | null>(null);
  const cur = parse(value);
  const [view, setView] = useState({ y: cur.y, m: cur.m });

  const place = useCallback(() => {
    const r = trigger.current?.getBoundingClientRect();
    if (!r) return;
    const width = Math.min(312, window.innerWidth - 16);
    const height = pop.current?.offsetHeight ?? 400;
    const below = window.innerHeight - r.bottom;
    const top = below >= height + 12 || below > r.top ? r.bottom + 6 : r.top - height - 6;
    const left = Math.max(8, Math.min(r.left, window.innerWidth - width - 8));
    setPos({ top: Math.max(8, top), left, width });
  }, []);

  useLayoutEffect(() => {
    if (open) place();
  }, [open, place, view]);

  useEffect(() => {
    if (!open) return;
    const close = (e: PointerEvent) => {
      const t = e.target as Node;
      if (!pop.current?.contains(t) && !trigger.current?.contains(t)) setOpen(false);
    };
    const key = (e: KeyboardEvent) => {
      if (e.key === "Escape") {
        // Tutup kalender saja, jangan ikut menutup dialog induk.
        e.preventDefault();
        e.stopPropagation();
        setOpen(false);
        trigger.current?.focus();
      }
    };
    document.addEventListener("pointerdown", close);
    document.addEventListener("keydown", key, true);
    window.addEventListener("resize", place);
    window.addEventListener("scroll", place, true);
    return () => {
      document.removeEventListener("pointerdown", close);
      document.removeEventListener("keydown", key, true);
      window.removeEventListener("resize", place);
      window.removeEventListener("scroll", place, true);
    };
  }, [open, place]);

  const set = (patch: Partial<ReturnType<typeof parse>>) => {
    const n = { ...cur, ...patch };
    onChange(`${n.y}-${pad(n.m + 1)}-${pad(n.d)}T${pad(n.hh)}:${pad(n.mm)}`);
  };

  const first = utc(view.y, view.m, 1);
  const lead = (first.getUTCDay() + 6) % 7;
  const days = utc(view.y, view.m + 1, 0).getUTCDate();
  const cells = [...Array<null>(lead).fill(null), ...Array.from({ length: days }, (_, i) => i + 1)];
  const today = jakartaDate();
  const month = new Intl.DateTimeFormat("id-ID", { month: "long", year: "numeric", timeZone: "UTC" }).format(first);
  const shift = (k: number) => {
    const d = utc(view.y, view.m + k, 1);
    setView({ y: d.getUTCFullYear(), m: d.getUTCMonth() });
  };

  return (
    <>
      <button
        ref={trigger}
        id={id}
        type="button"
        className={cx(styles.trigger, open && styles.open, className)}
        disabled={disabled}
        aria-haspopup="dialog"
        aria-expanded={open}
        aria-controls={popId}
        onClick={() => {
          if (!open) setView({ y: cur.y, m: cur.m });
          setOpen((o) => !o);
        }}
      >
        <span className={styles.value}>{label(value) || "Pilih tanggal"}</span>
        <Icon name="cal" size={16} />
      </button>
      {open ? (
        <div
          ref={pop}
          id={popId}
          role="dialog"
          aria-label="Pilih tanggal dan jam"
          className={styles.pop}
          style={pos ? { top: pos.top, left: pos.left, width: pos.width } : { visibility: "hidden" }}
        >
          <div className={styles.head}>
            <button type="button" className={styles.nav} onClick={() => shift(-1)} aria-label="Bulan sebelumnya">
              <Icon name="right" size={14} />
            </button>
            <b>{month}</b>
            <button type="button" className={styles.nav} onClick={() => shift(1)} aria-label="Bulan berikutnya">
              <Icon name="right" size={14} />
            </button>
          </div>
          <div className={styles.grid}>
            {WEEKDAYS.map((w) => (
              <span key={w} className={styles.wd}>
                {w}
              </span>
            ))}
            {cells.map((d, i) =>
              d === null ? (
                <span key={`e${i}`} />
              ) : (
                <button
                  key={d}
                  type="button"
                  className={cx(
                    styles.day,
                    "num",
                    view.y === cur.y && view.m === cur.m && d === cur.d && styles.sel,
                    `${view.y}-${pad(view.m + 1)}-${pad(d)}` === today && styles.today,
                  )}
                  onClick={() => set({ y: view.y, m: view.m, d })}
                >
                  {d}
                </button>
              ),
            )}
          </div>
          <div className={styles.time}>
            <label htmlFor={`${popId}-time`}>Jam (WIB)</label>
            <TimeInput
              id={`${popId}-time`}
              hh={cur.hh}
              mm={cur.mm}
              onChange={(hh, mm) => set({ hh, mm })}
            />
          </div>
          <div className={styles.foot}>
            <button type="button" className={cx(ui.btn, ui.sm, ui.solid)} onClick={() => setOpen(false)}>
              Selesai
            </button>
          </div>
        </div>
      ) : null}
    </>
  );
}
