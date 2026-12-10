import { Form, Head, Link } from "@inertiajs/react";
import { Field, form } from "@/components/ui/Field";
import { cx, ui } from "@/components/ui/Controls";
import type { AuthUser } from "@/types/inertia";
import pv from "@/components/business/profile.module.css";
import avatar from "@/components/layout/avatar.module.css";
import productStyles from "@/components/product/product.module.css";
import ak from "./akun.module.css";

/** Halaman akun: kartu akun (nama tampilan, ganti password, keluar). */
export default function Akun({ profile }: { profile: AuthUser }) {
  return (
    <>
      <Head title="Akun" />
      {/* Kartu akun bergaya kartu profil detail bisnis: nama tampilan + ganti password / keluar. */}
      <section className={cx(pv.card, ak.hero)} style={{ "--c": "var(--blue)" } as React.CSSProperties}>
        <div className={cx(pv.inner, ak.inner)}>
          <span className={cx(ak.avatar, avatar.box)} aria-hidden="true">
            {(profile.displayName || profile.username).slice(0, 1).toUpperCase()}
          </span>
          <div className={ak.who}>
            <h1>Halo, {profile.displayName || profile.username}</h1>
            <p>@{profile.username}</p>
          </div>
          <Form action="/akun" method="patch" className={cx(form.form, ak.form)}>
            {({ errors, processing }) => (
              <>
                <Field label="Nama tampilan" hint="Maksimal 40 karakter.">
                  {(id) => (
                    <input id={id} name="display_name" className={cx(form.input, ak.input)} maxLength={40} defaultValue={profile.displayName ?? ""} />
                  )}
                </Field>
                {errors.display_name ? (
                  <span className={form.hint} role="alert">
                    {errors.display_name}
                  </span>
                ) : null}
                <button type="submit" className={cx(productStyles.cta, ak.save)} disabled={processing}>
                  Simpan
                </button>
              </>
            )}
          </Form>
          <div className={ak.actions}>
            <Link href="/akun/password" className={ui.btn}>
              Ganti password
            </Link>
            <Link href="/keluar" method="post" as="button" className={ui.btn}>
              Keluar
            </Link>
          </div>
        </div>
      </section>
    </>
  );
}
