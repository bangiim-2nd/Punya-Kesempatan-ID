import type { Metadata } from "next";
import { VerifyEmailPanel } from "@/components/auth/VerifyEmailPanel";
import { AuthCard } from "@/components/auth/ui";

export const metadata: Metadata = { title: "Verifikasi email" };

/**
 * Tautan dari email mendarat di sini (GET). Halaman TIDAK mengonsumsi token;
 * konsumsi terjadi saat tombol ditekan (POST /api/bff/auth/verify) — §16.
 * Header: no-store, noindex, Referrer-Policy: no-referrer (next.config.ts).
 */
export default function VerifikasiEmailPage() {
  return (
    <AuthCard eyebrow="Akun Buka Jalan" title="Konfirmasi email">
      <VerifyEmailPanel />
    </AuthCard>
  );
}
