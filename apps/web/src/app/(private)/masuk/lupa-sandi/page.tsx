import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { ForgotPasswordForm } from "@/components/auth/PasswordForms";
import { AuthCard } from "@/components/auth/ui";
import { getLoginMethod } from "@/lib/bff/server-session";

export const metadata: Metadata = { title: "Atur kata sandi" };

export default function LupaSandiPage() {
  return (
    <AuthCard eyebrow="Akun Buka Jalan" title="Atur atau pulihkan kata sandi">
      <Suspense fallback={<AuthLoading />}>
        <Content />
      </Suspense>
    </AuthCard>
  );
}

async function Content() {
  await connection();
  let method;
  try {
    method = (await getLoginMethod()).method;
  } catch {
    return <AuthUnavailable retryHref="/masuk/lupa-sandi" />;
  }
  // Mode email-link tidak memakai kata sandi.
  if (method !== "password") redirect("/masuk");

  return <ForgotPasswordForm />;
}
