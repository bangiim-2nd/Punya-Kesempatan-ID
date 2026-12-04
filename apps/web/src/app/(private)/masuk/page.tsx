import type { Metadata } from "next";
import { connection } from "next/server";
import { Suspense } from "react";
import { AuthLoading, AuthUnavailable } from "@/components/auth/AuthUnavailable";
import { LoginForm } from "@/components/auth/LoginForm";
import { AuthCard } from "@/components/auth/ui";
import { getLoginMethod } from "@/lib/bff/server-session";

export const metadata: Metadata = { title: "Masuk" };

export default function MasukPage({ searchParams }: PageProps<"/masuk">) {
  return (
    <AuthCard eyebrow="Akun Buka Jalan" title="Masuk">
      <Suspense fallback={<AuthLoading />}>
        <LoginContent searchParams={searchParams} />
      </Suspense>
    </AuthCard>
  );
}

async function LoginContent({ searchParams }: { searchParams: PageProps<"/masuk">["searchParams"] }) {
  await connection();
  const next = (await searchParams).next;

  let config;
  try {
    config = await getLoginMethod();
  } catch {
    return <AuthUnavailable retryHref="/masuk" />;
  }

  return <LoginForm method={config.method} next={typeof next === "string" ? next : undefined} />;
}
