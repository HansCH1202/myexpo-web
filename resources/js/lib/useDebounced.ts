import { useEffect, useState } from "react";

/** Nilai yang baru ikut berubah setelah pengguna berhenti mengetik selama `ms` milidetik. */
export function useDebounced<T>(value: T, ms = 250): T {
  const [debounced, setDebounced] = useState(value);
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(value), ms);
    return () => clearTimeout(timer);
  }, [value, ms]);
  return debounced;
}
