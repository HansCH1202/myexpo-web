import { Head, router } from "@inertiajs/react";
import { useConfirm } from "@/components/ui/ConfirmDialog";
import { useState } from "react";
import { PostPreview } from "@/components/feed/PostPreview";
import { PostGrid } from "@/components/feed/PostCard";
import { CategoryDivider } from "@/components/product/CategoryChips";
import { StickerTag } from "@/components/product/StickerTag";
import { cx, Pill, ui } from "@/components/ui/Controls";
import { Field, form } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import { ImagePicker } from "@/components/ui/ImagePicker";
import { Select } from "@/components/ui/Select";
import { useToast } from "@/components/ui/Toast";
import { site } from "@/config/site";
import { formatTime } from "@/lib/time";
import type { Business, Category, Product } from "@/lib/types";
import { TrashIcon } from "./parts/ActionIcons";
import { SellerHeader } from "./parts/SellerHeader";
import { firstError, imageField } from "./parts/upload";
import s from "./parts/seller.module.css";
import pp from "./parts/postingan.module.css";

type SellerProduct = Product & { upvotes: number };
type MyPost = {
  id: string;
  caption: string;
  imageUrl: string | null;
  productId: string | null;
  pollQuestion: string | null;
  pollOptions: string[];
  votes: number;
  createdAt: string;
  hiddenAt: string | null;
  hiddenReason: string | null;
};
type Props = {
  business: Business;
  category: Category;
  products: SellerProduct[];
  usedToday: number;
  posts: MyPost[];
};

/** Contoh isi pilihan polling (placeholder), sesuai urutan kolom. */
const OPTION_EXAMPLES = ["Kopi Pandan", "Kopi Rempah", "Matcha Stroberi", "Teh Tarik"];

export default function Postingan({ business, category, products, usedToday, posts: mine }: Props) {
  const [confirm, confirmDialog] = useConfirm();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const left = Math.max(site.maxPostsPerDay - usedToday, 0);

  const [caption, setCaption] = useState("");
  const [imageUrl, setImageUrl] = useState<string | null>(null);
  const [productId, setProductId] = useState("");
  const [withPoll, setWithPoll] = useState(false);
  const [question, setQuestion] = useState("");
  const [options, setOptions] = useState(["", ""]);

  // Postingan yang dihapus tetap terhitung di kuota hari ini (server menandai, tidak membuang).
  const remove = async (p: { id: string; caption: string }) => {
    const ok = await confirm({
      title: "Hapus postingan?",
      message: "Kuota postingan hari ini tidak kembali.",
      confirmLabel: "Hapus",
      danger: true,
    });
    if (!ok) return;
    router.delete(`/penjual/postingan/${p.id}`, { preserveScroll: true });
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    router.post(
      "/penjual/postingan",
      {
        caption,
        product_id: productId,
        poll_question: withPoll ? question : "",
        poll_options: withPoll ? options : [],
        ...imageField("image", imageUrl, null),
      },
      {
        forceFormData: true,
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
        onSuccess: (page) => {
          if ((page.props as { notice?: { error?: string | null } }).notice?.error) return;
          setCaption("");
          setImageUrl(null);
          setProductId("");
          setWithPoll(false);
          setQuestion("");
          setOptions(["", ""]);
        },
        onError: (errors) => toast(firstError(errors) ?? "Postingan belum terbit."),
      },
    );
  };

  return (
    <>
      <Head title="Postingan" />
      <SellerHeader title="Postingan" showPhase={false} />
      <section className={s.board}>
        <div className={s.split}>
          <form className={cx(s.card, s.pad, form.form, pp.form)} onSubmit={submit}>
            <div className={s.cardH}>
              <h2>Tulis postingan</h2>
              {/* Teks label padat (bukan transparan), sama dengan label status voucher. */}
              <span className={s.highlights}>
                <StickerTag color={left ? "green" : "down"}>
                  Sisa kuota harian: {left} dari {site.maxPostsPerDay}
                </StickerTag>
              </span>
            </div>
            <ImagePicker shape="post" label="Gambar (opsional)" value={imageUrl} onChange={setImageUrl} />
            <Field label="Caption" hint={`${caption.length}/500`}>
              {(id) => (
                <textarea
                  id={id}
                  className={cx(form.input, form.body)}
                  value={caption}
                  maxLength={500}
                  required
                  placeholder="Contoh: Croffle cokelat tinggal 20 porsi untuk sesi siang!"
                  onChange={(e) => setCaption(e.target.value)}
                />
              )}
            </Field>
            <Field label="Produk terkait (opsional)">
              {(id) => (
                <Select
                  id={id}
                  value={productId}
                  onChange={setProductId}
                  options={[
                    { value: "", label: "Tanpa produk" },
                    ...products.map((p) => ({
                      value: p.id,
                      label: p.name,
                    })),
                  ]}
                />
              )}
            </Field>
            <label className={cx(form.check, pp.pollCheck)}>
              <input type="checkbox" checked={withPoll} onChange={(e) => setWithPoll(e.target.checked)} />
              Tambahkan polling
            </label>
            {withPoll ? (
              <>
                <Field label="Pertanyaan polling">
                  {(id) => (
                    <input
                      id={id}
                      className={cx(form.input, form.body)}
                      value={question}
                      maxLength={140}
                      placeholder="Contoh: Menu baru apa yang kamu mau?"
                      onChange={(e) => setQuestion(e.target.value)}
                    />
                  )}
                </Field>
                <div className={cx(form.row, pp.options)}>
                  {options.map((o, i) => (
                    <Field key={i} label={`Pilihan ${i + 1}`}>
                      {(id) => (
                        <input
                          id={id}
                          className={cx(form.input, form.body)}
                          value={o}
                          maxLength={60}
                          placeholder={`Contoh: ${OPTION_EXAMPLES[i] ?? "Pilihan lain"}`}
                          onChange={(e) => setOptions(options.map((x, j) => (j === i ? e.target.value : x)))}
                        />
                      )}
                    </Field>
                  ))}
                  {options.length < 4 ? (
                    <button
                      type="button"
                      className={cx(ui.btn, pp.addOption)}
                      onClick={() => setOptions([...options, ""])}
                    >
                      <Icon name="plus" size={14} />
                      Tambah pilihan
                    </button>
                  ) : null}
                </div>
              </>
            ) : null}
            <div className={form.actions}>
              <button type="submit" className={cx(ui.btn, ui.solid)} disabled={busy || !left}>
                {left ? "Upload" : "Kuota hari ini habis"}
              </button>
            </div>
          </form>

          <div className={cx(s.sticky, s.card, pp.preview)}>
            <span className={s.previewLabel}>Preview di Beranda Pengunjung</span>
            <PostPreview
              business={business}
              category={category}
              caption={caption.trim()}
              imageUrl={imageUrl}
              product={products.find((p) => p.id === productId)}
              upvotes={products.find((p) => p.id === productId)?.upvotes ?? 0}
              pollQuestion={withPoll ? question : ""}
              pollOptions={withPoll ? options : []}
            />
          </div>
        </div>

        {/* Pemisah hias seperti di sisi pengunjung. */}
        <CategoryDivider className={pp.divider} />

        <div className={pp.mine}>
          <div className={s.cardH}>
            <h2>Postingan Saya</h2>
            <span className={cx(s.count, "num")} title="Jumlah postingan">
              {mine.length}
            </span>
            <span />
          </div>
          {mine.length ? (
            <PostGrid>
              {mine.map((p) => (
                <div key={p.id} className={pp.item}>
                  {p.hiddenAt ? (
                    <div className={cx(s.card, s.pad)}>
                      <Pill color="down">Disembunyikan admin</Pill>
                      <p className={ui.note}>
                        “{p.caption}” — alasan: {p.hiddenReason}
                      </p>
                      <button type="button" className={cx(ui.btn, ui.sm, s.danger)} onClick={() => remove(p)}>
                        <TrashIcon />
                        Hapus
                      </button>
                    </div>
                  ) : (
                    <PostPreview
                      business={business}
                      category={category}
                      caption={p.caption}
                      imageUrl={p.imageUrl}
                      product={products.find((x) => x.id === p.productId)}
                      upvotes={products.find((x) => x.id === p.productId)?.upvotes ?? 0}
                      pollQuestion={p.pollQuestion ?? ""}
                      pollOptions={p.pollOptions}
                      votes={p.votes}
                      time={formatTime(p.createdAt)}
                      extraAction={
                        <button
                          type="button"
                          className={cx(ui.btn, s.danger, pp.remove)}
                          onClick={() => remove(p)}
                          aria-label="Hapus postingan"
                          title="Hapus postingan"
                        >
                          <TrashIcon />
                        </button>
                      }
                    />
                  )}
                </div>
              ))}
            </PostGrid>
          ) : (
            <p className={ui.note}>Belum ada postingan.</p>
          )}
        </div>
      </section>
      {confirmDialog}
    </>
  );
}
