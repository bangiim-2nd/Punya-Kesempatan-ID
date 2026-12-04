import type { Metadata } from "next";
import { Faq } from "@/components/program/Faq";
import { ProsePage } from "@/components/site/ProsePage";
import { faq } from "@/content/buka-jalan";

export const metadata: Metadata = {
  title: "Bantuan",
  description: "Pertanyaan umum seputar Buka Jalan 00 — Online Opportunity Lab.",
  alternates: { canonical: "/bantuan" },
};

export default function BantuanPage() {
  return (
    <ProsePage eyebrow="Bantuan" title="Pertanyaan umum" status="Kanal bantuan resmi (email/helpdesk) akan diumumkan bersama pembukaan pendaftaran.">
      <Faq items={faq} />
    </ProsePage>
  );
}
