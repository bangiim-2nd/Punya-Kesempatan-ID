import type { Metadata } from "next";
import { UnsubscribePanel } from "@/components/auth/UnsubscribePanel";
import { AuthCard } from "@/components/auth/ui";

/**
 * Tautan "Berhenti menerima pengingat" dari email tindak lanjut (AC11, RFC 8058).
 * GET tidak memproses apa pun; konsumsi via tombol (POST /api/unsubscribe).
 * Header: no-store, noindex, Referrer-Policy: no-referrer (next.config.ts).
 */
export const metadata: Metadata = {
  title: "Berhenti menerima pengingat",
  robots: { index: false, follow: false, nocache: true },
};

export default function BerhentiPengingatPage() {
  return (
    <AuthCard eyebrow="Tindak lanjut Buka Jalan" title="Berhenti menerima pengingat">
      <UnsubscribePanel />
    </AuthCard>
  );
}
