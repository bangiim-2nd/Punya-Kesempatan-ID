import type { Metadata } from "next";
import Link from "next/link";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { FollowUpConsentToggle, LogoutButton } from "@/components/account/AccountActions";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { SetPasswordForm } from "@/components/auth/PasswordForms";
import { Eyebrow, Wrap } from "@/components/site/SectionHead";
import { getCurrentUser, getLoginMethod } from "@/lib/bff/server-session";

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
export default function PasporPage({ searchParams }: PageProps<"/buka-jalan/paspor">) {
  return (
    <Wrap className="max-w-3xl">
      <Suspense fallback={<div className="py-16"><AuthLoading /></div>}>
        <AccountContent searchParams={searchParams} />
      </Suspense>
    </Wrap>
  );
}

async function AccountContent({ searchParams }: { searchParams: PageProps<"/buka-jalan/paspor">["searchParams"] }) {
  // WAJIB di luar try/catch: menandai komponen dinamis per-request. Jika sinyal
  // prerender tertangkap catch, halaman pribadi bisa ter-cache sebagai statis.
  await connection();

  let current;
  let config;
  try {
    [current, config] = await Promise.all([getCurrentUser(), getLoginMethod()]);
  } catch {
    return <div className="py-16"><AuthUnavailable retryHref="/buka-jalan/paspor" /></div>;
  }

  if (!current) redirect("/masuk?next=/buka-jalan/paspor");

  const { me, consents } = current;
  const followUpActive = consents.some((c) => c.purpose === "follow_up" && c.active);
  const promptPassword = me.login_method === "password" && !me.has_password;
  const askedForPassword = (await searchParams)["atur-sandi"] === "1";

  return (
    <div className="grid gap-4 py-8 sm:py-12">
      <section aria-labelledby="akun-title" className="rounded-bj bg-ink p-6 text-white sm:p-8">
        <Eyebrow className="text-[#ffac81]">Digital Passport</Eyebrow>
        <h1 id="akun-title" className="mt-2.5 font-display text-[clamp(28px,5vw,40px)] font-extrabold leading-tight tracking-[-0.035em]">
          Halo, {me.name}.
        </h1>
        <p className="mt-2 text-sm text-[#d5d9dd]">Masuk sebagai {me.email}</p>
        <p className="mt-4 rounded-[9px] bg-white/10 px-3 py-2.5 text-sm text-[#f7f4ee]">
          Paspor Explore → Connect → Start akan tersedia setelah registrasimu di program terkonfirmasi.
        </p>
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

      <div className="flex flex-wrap items-center justify-between gap-3">
        <Link href="/privasi" className="text-sm font-bold text-deep underline">Prinsip privasi</Link>
        <LogoutButton />
      </div>
    </div>
  );
}
