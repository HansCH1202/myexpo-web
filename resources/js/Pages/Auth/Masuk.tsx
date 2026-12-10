import { Form, Head, Link, usePage } from "@inertiajs/react";
import { useEffect, useRef } from "react";
import { AuthCard, authStyles } from "@/components/auth/AuthCard";
import productStyles from "@/components/product/product.module.css";
import { Field, form } from "@/components/ui/Field";
import { cx, ui } from "@/components/ui/Controls";

type Mode = "masuk" | "daftar";

type TurnstileApi = {
  render: (el: HTMLElement, options: Record<string, unknown>) => string;
  remove: (widgetId: string) => void;
};

const TURNSTILE_SRC = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";

/**
 * Widget Cloudflare Turnstile. Tokennya dikirim sebagai `turnstile_token` dan dicek di server.
 * Dirender eksplisit: saat pindah Masuk ↔ Daftar (tanpa muat ulang halaman), skripnya sudah
 * ada sehingga mode otomatis tidak akan menggambar widget lagi.
 */
function Turnstile({ siteKey }: { siteKey: string }) {
  const box = useRef<HTMLDivElement>(null);

  useEffect(() => {
    const w = window as Window & { turnstile?: TurnstileApi };
    let widgetId: string | undefined;
    let cancelled = false;
    const mount = () => {
      if (cancelled || !box.current || !w.turnstile || widgetId) return;
      widgetId = w.turnstile.render(box.current, {
        sitekey: siteKey,
        theme: "light",
        "response-field-name": "turnstile_token",
      });
    };

    let script = document.querySelector<HTMLScriptElement>(`script[src="${TURNSTILE_SRC}"]`);
    if (w.turnstile) {
      mount();
    } else {
      if (!script) {
        script = document.createElement("script");
        script.src = TURNSTILE_SRC;
        script.async = true;
        document.head.appendChild(script);
      }
      script.addEventListener("load", mount);
    }

    return () => {
      cancelled = true;
      script?.removeEventListener("load", mount);
      if (widgetId && w.turnstile) w.turnstile.remove(widgetId);
    };
  }, [siteKey]);

  return <div ref={box} />;
}

function ErrorText({ message }: { message?: string }) {
  return message ? (
    <span className={authStyles.error} role="alert">
      {message}
    </span>
  ) : null;
}

export default function Masuk({ mode }: { mode: Mode }) {
  const { turnstileSiteKey } = usePage().props;
  const daftar = mode === "daftar";

  return (
    <>
      <Head title={daftar ? "Daftar" : "Masuk"} />
      <AuthCard
        icon="user"
        title={daftar ? "Daftar" : "Masuk"}
        description={
          daftar
            ? "Buat akun pengunjung dengan username dan password. Tidak perlu email."
            : "Masuk dengan username dan password."
        }
        footer={
          <Link href="/" className={ui.link}>
            ← Kembali ke beranda
          </Link>
        }
      >
        <Form
          action={daftar ? "/daftar" : "/masuk"}
          method="post"
          className={cx(form.form, authStyles.form)}
          resetOnError={["password", "password_confirmation"]}
        >
          {({ errors, processing }) => (
            <>
              <Field label="Username" hint={daftar ? "3–20 karakter: huruf kecil, angka, atau garis bawah." : undefined}>
                {(id) => (
                  <input
                    id={id}
                    name="username"
                    className={form.input}
                    autoComplete="username"
                    autoCapitalize="none"
                    spellCheck={false}
                    maxLength={daftar ? 20 : 40}
                    required
                  />
                )}
              </Field>
              <ErrorText message={errors.username} />

              {daftar ? (
                <Field label="Nama tampilan (opsional)">
                  {(id) => <input id={id} name="display_name" className={form.input} maxLength={40} />}
                </Field>
              ) : null}

              <Field label="Password" hint={daftar ? "Minimal 8 karakter." : undefined}>
                {(id) => (
                  <input
                    id={id}
                    name="password"
                    type="password"
                    className={form.input}
                    autoComplete={daftar ? "new-password" : "current-password"}
                    required
                  />
                )}
              </Field>
              <ErrorText message={errors.password} />

              {daftar ? (
                <Field label="Ulangi password">
                  {(id) => (
                    <input
                      id={id}
                      name="password_confirmation"
                      type="password"
                      className={form.input}
                      autoComplete="new-password"
                      required
                    />
                  )}
                </Field>
              ) : null}

              {daftar && turnstileSiteKey ? <Turnstile siteKey={turnstileSiteKey} /> : null}

              <button type="submit" className={cx(productStyles.cta, authStyles.submit)} disabled={processing}>
                {processing ? "Memproses…" : daftar ? "Daftar" : "Masuk"}
              </button>
            </>
          )}
        </Form>

        <p className={authStyles.note}>
          {daftar ? (
            <>
              Sudah punya akun? <Link href="/masuk">Masuk</Link>
            </>
          ) : (
            <>
              Belum punya akun? <Link href="/daftar">Daftar</Link>. Akun penjual dibuat oleh panitia.
            </>
          )}
        </p>
      </AuthCard>
    </>
  );
}
