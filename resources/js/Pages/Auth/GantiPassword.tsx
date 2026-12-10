import { Form, Head, Link } from "@inertiajs/react";
import { AuthCard, authStyles } from "@/components/auth/AuthCard";
import productStyles from "@/components/product/product.module.css";
import { Field, form } from "@/components/ui/Field";
import { cx, ui } from "@/components/ui/Controls";

export default function GantiPassword({ forced }: { forced: boolean }) {
  return (
    <>
      <Head title="Ganti password" />
      <AuthCard
        icon="shield"
        title="Ganti password"
        description={
          forced
            ? "Password akunmu baru saja direset panitia. Buat password baru dulu sebelum lanjut."
            : "Setelah diganti, akun ini otomatis keluar dari perangkat lain."
        }
        footer={
          forced ? undefined : (
            <button type="button" className={ui.link} onClick={() => window.history.back()}>
              ← Kembali
            </button>
          )
        }
      >
        <Form action="/akun/password" method="put" className={cx(form.form, authStyles.form)} resetOnError resetOnSuccess>
          {({ errors, processing }) => (
            <>
              <Field label={forced ? "Password sementara dari panitia" : "Password lama"}>
                {(id) => (
                  <input id={id} name="current_password" type="password" className={form.input} autoComplete="current-password" required />
                )}
              </Field>
              {errors.current_password ? (
                <span className={authStyles.error} role="alert">
                  {errors.current_password}
                </span>
              ) : null}

              <Field label="Password baru" hint="Minimal 8 karakter.">
                {(id) => <input id={id} name="password" type="password" className={form.input} autoComplete="new-password" required />}
              </Field>
              {errors.password ? (
                <span className={authStyles.error} role="alert">
                  {errors.password}
                </span>
              ) : null}

              <Field label="Ulangi password baru">
                {(id) => (
                  <input id={id} name="password_confirmation" type="password" className={form.input} autoComplete="new-password" required />
                )}
              </Field>

              <button type="submit" className={cx(productStyles.cta, authStyles.submit)} disabled={processing}>
                {processing ? "Menyimpan…" : "Simpan password"}
              </button>
            </>
          )}
        </Form>

        <p className={authStyles.note}>
          Mau keluar dulu?{" "}
          <Link href="/keluar" method="post" as="button">
            Keluar
          </Link>
        </p>
      </AuthCard>
    </>
  );
}
