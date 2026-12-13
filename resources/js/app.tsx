import "@fontsource-variable/inter";
import "./globals.css";
import { createInertiaApp } from "@inertiajs/react";
import { createRoot } from "react-dom/client";
import AdminLayout from "./Layouts/AdminLayout";
import AuthLayout from "./Layouts/AuthLayout";
import SellerLayout from "./Layouts/SellerLayout";
import VisitorLayout from "./Layouts/VisitorLayout";
import { resetZoomOnNavigate } from "./lib/resetZoom";

const appName = "MyExpo";

resetZoomOnNavigate();

createInertiaApp({
  title: (title) => (title ? `${title} · ${appName}` : appName),
  resolve: (name) => {
    const pages = import.meta.glob("./Pages/**/*.tsx", { eager: true });
    const page = pages[`./Pages/${name}.tsx`];
    if (!page) throw new Error(`Halaman tidak ditemukan: ${name}`);
    return page as never;
  },
  // Layout dipilih dari folder halaman, dan tetap terpasang saat pindah halaman.
  layout: (name) => {
    if (name.startsWith("Auth/")) return AuthLayout;
    if (name.startsWith("Penjual/")) return SellerLayout;
    if (name.startsWith("Admin/")) return AdminLayout;
    if (name.startsWith("Pengunjung/")) return VisitorLayout;
    return null;
  },
  setup({ el, App, props }) {
    createRoot(el).render(<App {...props} />);
  },
  progress: { color: "#888" },
});
