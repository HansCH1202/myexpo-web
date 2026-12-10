import { useEffect } from "react";

/** Area ini selalu tampil terang, walau perangkat memakai mode gelap (lihat globals.css). */
export function useAlwaysLight() {
  useEffect(() => {
    const root = document.documentElement;
    root.dataset.theme = "light";
    return () => {
      delete root.dataset.theme;
    };
  }, []);
}
