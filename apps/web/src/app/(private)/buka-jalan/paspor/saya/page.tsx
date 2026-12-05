import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { DeletionRequestForm, FollowUpConsentToggle, LogoutButton } from "@/components/account/AccountActions";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { SetPasswordForm } from "@/components/auth/PasswordForms";
import { PageHead, StampBadge } from "@/components/passport/PassportParts";
import { getCurrentUser, getDeletionRequest, getLoginMethod, getMyPassport, getMyRegistrations } from "@/lib/bff/server-session";

/**
 * Halaman pribadi: noindex di sini (dan di layout (private)); Cache-Control: no-store +
 * X-Robots-Tag dipasang next.config.ts untuk /buka-jalan/paspor/**. Dengan Cache
 * Components, `force-dynamic` tidak dipakai — render per-request dijamin connection().
 */
export const metadata: Metadata = {
  title: "Paspor saya",
  robots: { index: false, follow: false, nocache: true },
};

/**
 * E03: halaman akun minimal di rute paspor (dilindungi sesi). Tampilan Digital
 * Passport lengkap — jalur, stempel, katalog, rencana — dikerjakan di E05.
 */
const REG_LABEL = {
  pending_verification: "Menunggu verifikasi email",
  confirmed: "Terkonfirmasi",
  waitlisted: "Daftar tunggu",
  cancelled: "Dibatalkan",
  expired: "Kedaluwarsa",
} as const;

export default function PasporSayaPage({ searchParams }: PageProps<"/buka-jalan/paspor/saya">) {
  return (
    <Suspense fallback={<div className="py-16"><AuthLoading /></div>}>
      <AccountContent searchParams={searchParams} />
    </Suspense>
  );
}

async function AccountContent({ searchParams }: { searchParams: PageProps<"/buka-jalan/paspor/saya">["searchParams"] }) {
  // WAJIB di luar try/catch: menandai komponen dinamis per-request. Jika sinyal
  // prerender tertangkap catch, halaman pribadi bisa ter-cache sebagai statis.
  await connection();

  let current;
  let config;
  let registrations;
  let passport;
  let deletion;
  try {
    [current, config, registrations, passport, deletion] = await Promise.all([
      getCurrentUser(),
      getLoginMethod(),
      getMyRegistrations(),
      getMyPassport(),
      getDeletionRequest(),
    ]);
  } catch {
    return <div className="py-16"><AuthUnavailable retryHref="/buka-jalan/paspor/saya" /></div>;
  }

  if (!current) redirect("/masuk?next=/buka-jalan/paspor/saya");

  const { me, consents } = current;
  const followUpActive = consents.some((c) => c.purpose === "follow_up" && c.active);
  const promptPassword = me.login_method === "password" && !me.has_password;
  const askedForPassword = (await searchParams)["atur-sandi"] === "1";

  return (
    <div className="grid gap-4">
      <PageHead
        eyebrow="04 / Your personal progress"
        title="Paspor saya"
        lead="Catatan perjalanan dan pengaturan akunmu. Tidak ada peringkat antar peserta."
      />
      <p className="text-sm text-muted">Masuk sebagai <b className="text-ink">{me.name}</b> ({me.email})</p>

      {passport.state === "ok" ? (
        <section aria-labelledby="stamp-title" className="grid gap-4 rounded-[18px] border border-line bg-paper p-5 sm:p-6">
          <div className="flex items-center justify-between">
            <h2 id="stamp-title" className="font-display text-xl font-bold">Koleksi stempel</h2>
            <span className="rounded-full bg-cream px-2.5 py-1 text-xs font-bold">{passport.passport.progress.stamps} / 3</span>
          </div>
          <ul className="grid grid-cols-3 gap-3 text-center">
            {passport.passport.missions.map((m) => (
              <li key={m.code} className="grid justify-items-center gap-1.5">
                <StampBadge mission={m} large />
                <b className="text-sm">{m.stamp_label}</b>
                <small className="text-xs text-muted">{m.awarded ? "Diperoleh" : "Belum"}</small>
              </li>
            ))}
          </ul>
          <p className="text-xs text-muted">Stempel adalah catatan perjalanan — bukan sertifikat kompetensi atau jaminan pekerjaan.</p>
        </section>
      ) : null}

      <section aria-labelledby="reg-title" className="grid gap-3 rounded-[18px] border border-line bg-paper p-5 sm:p-6">
        <h2 id="reg-title" className="font-display text-xl font-bold">Pendaftaran saya</h2>
        {registrations && registrations.length > 0 ? (
          <ul className="grid gap-2">
            {registrations.map((r) => (
              <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-line px-4 py-3">
                <span>
                  <b className="block text-sm">{r.program_title}</b>
                  <small className="text-muted">{r.lab_title} • {REG_LABEL[r.status]}</small>
                </span>
                <Link href={`/buka-jalan/${r.program_slug}/konfirmasi`} className="text-sm font-bold text-deep underline">
                  Lihat status
                </Link>
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-muted">
            Belum ada pendaftaran. <Link href="/buka-jalan/00#registrasi" className="font-bold text-deep underline">Lihat program</Link>
          </p>
        )}
      </section>

      {promptPassword || me.login_method === "password" ? (
        <section aria-labelledby="sandi-title" className="grid gap-3 rounded-[18px] border border-line bg-paper p-5 sm:p-6">
          <h2 id="sandi-title" className="font-display text-xl font-bold">Kata sandi</h2>
          {promptPassword && askedForPassword ? (
            <p role="status" className="text-sm text-muted">Email terverifikasi. Buat kata sandi untuk masuk berikutnya.</p>
          ) : null}
          <SetPasswordForm hasPassword={me.has_password} minLength={config.minLength} />
        </section>
      ) : null}

      <section aria-labelledby="tindak-lanjut-title" className="grid gap-3 rounded-[18px] border border-line bg-paper p-5 sm:p-6">
        <h2 id="tindak-lanjut-title" className="font-display text-xl font-bold">Tindak lanjut</h2>
        <FollowUpConsentToggle active={followUpActive} policyVersion={config.privacyNoticeVersion} />
      </section>

      <section aria-labelledby="hapus-data-title" className="grid gap-3 rounded-[18px] border border-line bg-paper p-5 sm:p-6">
        <h2 id="hapus-data-title" className="font-display text-xl font-bold">Hapus data saya</h2>
        <DeletionRequestForm status={deletion} />
      </section>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <Link href="/privasi" className="text-sm font-bold text-deep underline">Prinsip privasi</Link>
        <LogoutButton />
      </div>
    </div>
  );
}
