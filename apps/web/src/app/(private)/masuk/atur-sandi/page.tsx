import type { Metadata } from "next";
import { connection } from "next/server";
import { Suspense } from "react";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { ResetPasswordForm } from "@/components/auth/PasswordForms";
import { AuthCard } from "@/components/auth/ui";
import { getLoginMethod } from "@/lib/bff/server-session";

export const metadata: Metadata = { title: "Atur kata sandi" };

/** Dibuka dari tautan email (?t=). Token dikonsumsi via POST saat form dikirim. */
export default function AturSandiPage() {
  return (
    <AuthCard eyebrow="Akun Buka Jalan" title="Buat kata sandi baru">
      <Suspense fallback={<AuthLoading />}>
        <Content />
      </Suspense>
    </AuthCard>
  );
}

async function Content() {
  await connection();
  let minLength;
  try {
    minLength = (await getLoginMethod()).minLength;
  } catch {
    return <AuthUnavailable retryHref="/masuk/lupa-sandi" />;
  }
  return <ResetPasswordForm minLength={minLength} />;
}
