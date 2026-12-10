import { useEffect } from "react";
import { AppProviders } from "@/components/layout/AppProviders";
import styles from "./auth.module.css";

/** Halaman masuk, daftar, dan ganti password (tanpa navigasi). Selalu tampil terang. */
export default function AuthLayout({ children }: { children: React.ReactNode }) {
  // Sama dengan area pengunjung: abaikan mode gelap perangkat (lihat globals.css).
  useEffect(() => {
    const root = document.documentElement;
    root.dataset.theme = "light";
    return () => {
      delete root.dataset.theme;
    };
  }, []);

  return (
    <AppProviders>
      <main className={styles.page}>{children}</main>
    </AppProviders>
  );
}
