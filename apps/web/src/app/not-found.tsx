import Link from "next/link";

export default function NotFound() {
  return (
    <main id="main" className="mx-auto grid w-[min(640px,calc(100%-28px))] flex-1 content-center gap-4 py-20">
      <p className="text-[11px] font-extrabold uppercase tracking-[1.7px] text-deep">404</p>
      <h1 className="font-display text-4xl font-extrabold tracking-[-0.035em]">Halaman tidak ditemukan</h1>
      <p className="text-muted">Halaman yang kamu cari tidak tersedia atau belum dipublikasikan.</p>
      <Link href="/" className="w-fit rounded-[11px] bg-orange px-5 py-3 font-extrabold text-ink hover:bg-[#FF7B40]">
        Kembali ke beranda
      </Link>
    </main>
  );
}
