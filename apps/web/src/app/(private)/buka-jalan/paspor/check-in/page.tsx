import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { CheckInForm } from "@/components/passport/CheckInForm";
import { NoPassport, PageHead } from "@/components/passport/PassportParts";
import { getCheckIn, getMyPassport } from "@/lib/bff/server-session";
import { formatDate } from "@/lib/format";

/** Halaman pribadi: noindex (+ no-store dari next.config.ts untuk /buka-jalan/paspor/**). */
export const metadata: Metadata = {
  title: "Opportunity Check-In",
  robots: { index: false, follow: false, nocache: true },
};

const SELF = "/buka-jalan/paspor/check-in";

export default function CheckInPage() {
  return (
    <Suspense fallback={<div className="py-16"><AuthLoading /></div>}>
      <Content />
    </Suspense>
  );
}

async function Content() {
  await connection();

  let passport;
  let checkIn = null;
  try {
    passport = await getMyPassport();
    if (passport.state === "ok") checkIn = await getCheckIn(passport.passport.registration_id);
  } catch {
    return <AuthUnavailable retryHref={SELF} />;
  }
  if (passport.state === "anon") redirect(`/masuk?next=${SELF}`);
  if (passport.state === "none" || checkIn === null) return <NoPassport />;

  return (
    <div className="grid gap-5">
      <PageHead
        eyebrow="Opportunity Check-In · sukarela"
        title="Apa yang kamu butuhkan?"
        lead="Empat pertanyaan singkat (±2 menit) agar fasilitator menyiapkan bantuan yang relevan. Tidak wajib dan tidak memengaruhi aksesmu ke layanan."
      />
      <section className="rounded-[18px] border border-line bg-paper p-5 sm:p-6">
        {checkIn.submitted_at ? (
          <p className="mb-4 text-sm text-muted">
            Dikirim {formatDate(checkIn.submitted_at)}
            {checkIn.updated_at ? ` · diperbarui ${formatDate(checkIn.updated_at)}` : ""}.
          </p>
        ) : null}
        <h2 id="checkin-title" className="sr-only">Formulir Opportunity Check-In</h2>
        <CheckInForm registrationId={passport.passport.registration_id} checkIn={checkIn} />
      </section>
      <p className="text-xs text-muted">
        Jawaban dipakai untuk menyiapkan dan mengevaluasi layanan ini (dasar: persetujuan layanan), hanya dalam bentuk jumlah agregat
        tanpa nama dan per akhir bulan. Teks bebasmu tidak ditampilkan dalam laporan. Riset atau publikasi di luar layanan memerlukan
        persetujuan riset terpisah.
      </p>
    </div>
  );
}
